import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import GeneralBudgetReportsSection from './components/GeneralBudgetReportsSection';
import AccountStatementsExtraSection from './components/AccountStatementsExtraSection';
import DiscountsReportSection from './components/DiscountsReportSection';
import AuditExecutiveReportsSection from './components/AuditExecutiveReportsSection';
import {
    AlertCircle,
    AlertTriangle,
    ArrowDownLeft,
    ArrowLeftRight,
    ArrowRight,
    ArrowUpRight,
    Ban,
    BarChart3,
    Bell,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    CreditCard,
    Download,
    FileSpreadsheet,
    FileText,
    Filter,
    Landmark,
    Layers,
    ListOrdered,
    Percent,
    PieChart,
    Printer,
    Receipt,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldAlert,
    ShieldCheck,
    TrendingDown,
    TrendingUp,
    User,
    Users,
    UserX,
    Wallet,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const pct = (part, total) => {
    const t = Number(total || 0);
    if (t <= 0) return 0;
    return Math.min(100, Math.round((Number(part || 0) / t) * 1000) / 10);
};

const METHOD_META = {
    cash: { label: 'نقدي', color: 'bg-emerald-500', soft: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300', Icon: Wallet },
    bank_transfer: { label: 'تحويل بنكي', color: 'bg-indigo-500', soft: 'bg-indigo-50 text-indigo-700 dark:bg-indigo-900/30 dark:text-indigo-300', Icon: Landmark },
    pos_card: { label: 'بطاقة / POS', color: 'bg-sky-500', soft: 'bg-sky-50 text-sky-700 dark:bg-sky-900/30 dark:text-sky-300', Icon: CreditCard },
    cheque: { label: 'شيك', color: 'bg-amber-500', soft: 'bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300', Icon: FileText },
    online: { label: 'إلكتروني', color: 'bg-violet-500', soft: 'bg-violet-50 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300', Icon: CreditCard },
};

const getMethodMeta = (m) =>
    METHOD_META[m] || {
        label: m || 'غير محدد',
        color: 'bg-slate-400',
        soft: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
        Icon: Wallet,
    };

const DirectionBadge = ({ direction }) => {
    if (direction === 'refund') {
        return (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200/70 dark:bg-rose-900/25 dark:text-rose-300 dark:border-rose-800/60">
                <ArrowUpRight size={11} />
                استرداد
            </span>
        );
    }
    if (direction === 'credit_note') {
        return (
            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/70 dark:bg-indigo-900/25 dark:text-indigo-300 dark:border-indigo-800/60">
                <FileText size={11} />
                إشعار دائن
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/70 dark:bg-emerald-900/25 dark:text-emerald-300 dark:border-emerald-800/60">
            <ArrowDownLeft size={11} />
            قبض
        </span>
    );
};

const SeverityBadge = ({ days }) => {
    const d = Number(days || 0);
    if (d > 90) {
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200/80 dark:bg-rose-900/30 dark:text-rose-300 dark:border-rose-800/60 tabular-nums whitespace-nowrap">
                <AlertTriangle size={11} />
                {d} يوم
            </span>
        );
    }
    if (d > 60) {
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[11px] font-bold bg-orange-50 text-orange-700 border border-orange-200/80 dark:bg-orange-900/30 dark:text-orange-300 dark:border-orange-800/60 tabular-nums whitespace-nowrap">
                <Clock size={11} />
                {d} يوم
            </span>
        );
    }
    if (d > 30) {
        return (
            <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200/80 dark:bg-amber-900/30 dark:text-amber-300 dark:border-amber-800/60 tabular-nums whitespace-nowrap">
                <Clock size={11} />
                {d} يوم
            </span>
        );
    }
    return (
        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200/80 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700 tabular-nums whitespace-nowrap">
            {d} يوم
        </span>
    );
};

export default function FinanceReportsIndex({
    generalReport = null,
    revenueBudgetReport = null,
    cashFlowBudgetReport = null,
    discountsBudgetReport = null,
    batchStatementsReport = null,
    creditBalancesReport = null,
    collectorStatementReport = null,
    bankStatementReport = null,
    discountsReport = null,
    discountsSummaryReport = null,
    fixedDiscountsReport = null,
    percentageDiscountsReport = null,
    percentageVariancesReport = null,
    discountsDigestSummaryReport = null,
    discountsDigestDetailedReport = null,
    studentsWithoutDiscountsReport = null,
    branchesComparisonReport = null,
    voidedRefundsReport = null,
    transfersReport = null,
    financialHoldsReport = null,
    discountRules = [],
    canManageBudgets = false,
    collectionReport,
    agingReport,
    nonPayersReport,
    movementsReport,
    cashboxReport,
    byPaidReport,
    byFeeItemReport,
    detailedTuitionReport,
    remainingFeesReport,
    remainingInstallmentsReport,
    remainingByParentReport,
    remainingParentInstallmentsReport,
    missingFeesReport,
    statementStudents = [],
    selectedStatementStudent = null,
    accountStatement = null,
    studentFeeItemStatement = null,
    statementParents = [],
    parentAccountStatement = null,
    setting,
    academicYears = [],
    grades = [],
    divisions = [],
    feeTypes = [],
    collectors = [],
    branches = [],
    canSwitchBranches = false,
    can = {},
    filters = {},
}) {
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';

    const STATEMENT_TABS = [
        'non_payers',
        'movements',
        'cashbox',
        'by_paid',
        'by_item',
        'tuition_details',
        'remaining',
        'remaining_installments',
        'remaining_parent',
        'remaining_parent_installments',
        'missing_fees',
    ];

    const GENERAL_TABS = [
        'general',
        'general_revenue_budget',
        'general_cashflow_budget',
        'general_discounts_budget',
    ];

    const ACCOUNT_STATEMENT_TABS = ['account_statements', 'parent_statement', 'batch_statements', 'credit_balances', 'collector_statement', 'bank_statement'];
    const DISCOUNT_TABS = [
        'discounts',
        'discounts_summary',
        'discounts_fixed',
        'discounts_percentage',
        'discounts_variances',
        'discounts_digest_summary',
        'discounts_digest_detailed',
        'students_without_discounts',
    ];
    const canViewBranchesComparison = Boolean(can.branches_comparison ?? canSwitchBranches);
    const AUDIT_TABS = canViewBranchesComparison
        ? ['branches_comparison', 'voided_refunds', 'transfers_report', 'financial_holds']
        : ['voided_refunds', 'transfers_report', 'financial_holds'];

    const [tab, setTab] = useState(
        [...GENERAL_TABS, 'collection', 'aging', ...DISCOUNT_TABS, ...ACCOUNT_STATEMENT_TABS, ...STATEMENT_TABS, ...AUDIT_TABS].includes(filters?.tab)
            ? filters.tab
            : 'collection'
    );
    const [lastGeneralTab, setLastGeneralTab] = useState(
        GENERAL_TABS.includes(filters?.tab) ? filters.tab : 'general'
    );
    const [lastStatementTab, setLastStatementTab] = useState(
        STATEMENT_TABS.includes(filters?.tab) ? filters.tab : 'non_payers'
    );
    const [lastAccountStatementTab, setLastAccountStatementTab] = useState(
        ACCOUNT_STATEMENT_TABS.includes(filters?.tab) ? filters.tab : 'account_statements'
    );
    const [lastDiscountTab, setLastDiscountTab] = useState(
        DISCOUNT_TABS.includes(filters?.tab) ? filters.tab : 'discounts'
    );
    const [lastAuditTab, setLastAuditTab] = useState(
        AUDIT_TABS.includes(filters?.tab)
            ? filters.tab
            : (canViewBranchesComparison ? 'branches_comparison' : 'voided_refunds')
    );
    const isGeneralTab = GENERAL_TABS.includes(tab);
    const isStatementTab = STATEMENT_TABS.includes(tab);
    const isAccountStatementTab = ACCOUNT_STATEMENT_TABS.includes(tab);
    const isDiscountTab = DISCOUNT_TABS.includes(tab);
    const isAuditTab = AUDIT_TABS.includes(tab);

    const [tabLoading, setTabLoading] = useState(false);

    useEffect(() => {
        if (!filters?.tab) return;
        const incoming = filters.tab;
        if (GENERAL_TABS.includes(incoming)) setLastGeneralTab(incoming);
        else if (STATEMENT_TABS.includes(incoming)) setLastStatementTab(incoming);
        else if (ACCOUNT_STATEMENT_TABS.includes(incoming)) setLastAccountStatementTab(incoming);
        else if (DISCOUNT_TABS.includes(incoming)) setLastDiscountTab(incoming);
        else if (AUDIT_TABS.includes(incoming)) setLastAuditTab(incoming);
        setTab(incoming);
    }, [filters?.tab]);

    const navigateTab = (nextTab) => {
        if (GENERAL_TABS.includes(nextTab)) setLastGeneralTab(nextTab);
        else if (STATEMENT_TABS.includes(nextTab)) setLastStatementTab(nextTab);
        else if (ACCOUNT_STATEMENT_TABS.includes(nextTab)) setLastAccountStatementTab(nextTab);
        else if (DISCOUNT_TABS.includes(nextTab)) setLastDiscountTab(nextTab);
        else if (AUDIT_TABS.includes(nextTab)) setLastAuditTab(nextTab);
        setTab(nextTab);

        router.get(
            route('finance.reports.index'),
            { ...filters, tab: nextTab },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setTabLoading(true),
                onFinish: () => setTabLoading(false),
            }
        );
    };

    const selectGeneralTab = (key) => navigateTab(key);
    const selectStatementTab = (key) => navigateTab(key);
    const selectAccountStatementTab = (key) => navigateTab(key);
    const selectDiscountTab = (key) => navigateTab(key);
    const [dismissedFlash, setDismissedFlash] = useState(false);

    // Client-side search & bucket filter
    const [collectionSearch, setCollectionSearch] = useState('');
    const [agingSearch, setAgingSearch] = useState('');
    const [nonPayersSearch, setNonPayersSearch] = useState('');
    const [movementsSearch, setMovementsSearch] = useState('');
    const [cashboxSearch, setCashboxSearch] = useState('');
    const [byPaidSearch, setByPaidSearch] = useState('');
    const [byItemSearch, setByItemSearch] = useState('');
    const [tuitionSearch, setTuitionSearch] = useState('');
    const [remainingSearch, setRemainingSearch] = useState('');
    const [remInstSearch, setRemInstSearch] = useState('');
    const [remParentSearch, setRemParentSearch] = useState('');
    const [remPISearch, setRemPISearch] = useState('');
    const [missingSearch, setMissingSearch] = useState('');
    const [stmtStudentSearch, setStmtStudentSearch] = useState('');
    const [stmtParentSearch, setStmtParentSearch] = useState('');
    const [activeBucket, setActiveBucket] = useState('all'); // all | bucket_0_30 | bucket_31_60 | bucket_61_90 | bucket_over_90

    // Bulk remind modals
    const [showRemindModal, setShowRemindModal] = useState(false);
    const [remindMinDays, setRemindMinDays] = useState(30);
    const [sendingRemind, setSendingRemind] = useState(false);
    const [showNonPayersRemindModal, setShowNonPayersRemindModal] = useState(false);
    const [sendingNonPayersRemind, setSendingNonPayersRemind] = useState(false);

    useEffect(() => {
        setDismissedFlash(false);
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        const onKeyDown = (e) => {
            if (e.key === 'Escape') {
                setShowRemindModal(false);
                setShowNonPayersRemindModal(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const applyFilter = (key, val) => {
        let nextFilters = { ...filters, [key]: val, tab };
        if (key === 'branch_id') {
            nextFilters = {
                ...nextFilters,
                academic_year_id: '',
                grade_id: '',
                division_id: '',
                fee_type_id: '',
                received_by: '',
                missing_fee_type_id: '',
                statement_student_id: '',
                statement_parent_id: '',
                bank_name: '',
                discount_rule_id: '',
                discount_status: '',
                discount_percent: '',
                only_variances: '1',
                exclude_pending: '',
                audit_record_type: 'all',
                transfer_type: 'all',
                transfer_status: 'all',
                transfer_review_status: 'all',
                hold_status: 'all',
            };
        } else if (key === 'academic_year_id' || key === 'grade_id') {
            nextFilters.division_id = '';
        }
        router.get(
            route('finance.reports.index'),
            nextFilters,
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setTabLoading(true),
                onFinish: () => setTabLoading(false),
            }
        );
    };

    const queryStr = useMemo(
        () =>
            new URLSearchParams(
                Object.entries(filters).filter(([, v]) => v !== '' && v !== null && v !== undefined)
            ).toString(),
        [filters]
    );

    const payments = collectionReport?.payments || [];
    const byMethod = collectionReport?.by_method || [];
    const byCollector = useMemo(
        () => [...(collectionReport?.by_collector || [])].sort((a, b) => Number(b.total || 0) - Number(a.total || 0)),
        [collectionReport?.by_collector]
    );

    const filteredPayments = useMemo(() => {
        const q = collectionSearch.trim().toLowerCase();
        if (!q) return payments;
        return payments.filter((p) =>
            [
                p.receipt_number,
                p.reference_no,
                p.student?.user?.name,
                p.received_by?.name,
                getMethodMeta(p.payment_method).label,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [payments, collectionSearch]);

    const agingTotals = agingReport?.totals || {};
    const agingStudents = agingReport?.students || [];

    const nonPayersTotals = nonPayersReport?.totals || {};
    const nonPayersStudents = nonPayersReport?.students || [];

    const movementsTotals = movementsReport?.totals || {};
    const movementsStudents = movementsReport?.students || [];

    const cashboxTotals = cashboxReport?.totals || {};
    const cashboxRows = cashboxReport?.rows || [];
    const cashboxByMethod = cashboxReport?.by_method || [];
    const cashboxBatches = cashboxReport?.batches || [];

    const byPaidTotals = byPaidReport?.totals || {};
    const byPaidStudents = byPaidReport?.students || [];

    const byItemSummary = byFeeItemReport?.summary || [];
    const byItemDetails = byFeeItemReport?.details || [];
    const byItemTotals = byFeeItemReport?.totals || {};

    const tuitionFeeColumns = detailedTuitionReport?.fee_columns || [];
    const tuitionRows = detailedTuitionReport?.rows || [];
    const tuitionTotals = detailedTuitionReport?.totals || {};

    const remainingStudents = remainingFeesReport?.students || [];
    const remainingTotals = remainingFeesReport?.totals || {};

    const remInstRows = remainingInstallmentsReport?.rows || [];
    const remInstNumbers = remainingInstallmentsReport?.installment_numbers || [];
    const remInstTotals = remainingInstallmentsReport?.totals || {};

    const remParents = remainingByParentReport?.parents || [];
    const remParentTotals = remainingByParentReport?.totals || {};

    const remPICols = remainingParentInstallmentsReport?.installment_columns || [];
    const remPIParents = remainingParentInstallmentsReport?.parents || [];
    const remPITotals = remainingParentInstallmentsReport?.totals || {};

    const missingRows = missingFeesReport?.rows || [];
    const missingTotals = missingFeesReport?.totals || {};

    const filteredMissingRows = useMemo(() => {
        const q = missingSearch.trim().toLowerCase();
        if (!q) return missingRows;
        return missingRows.filter((row) =>
            [
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
                row.parent_name,
                row.parent_phone,
                row.invoice_number,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [missingRows, missingSearch]);

    const filteredStatementStudents = useMemo(() => {
        const q = stmtStudentSearch.trim().toLowerCase();
        if (!q) return statementStudents.slice(0, 200);
        return statementStudents
            .filter((s) =>
                [s.name, s.username, s.grade_name, s.division_name].some((val) =>
                    String(val || '').toLowerCase().includes(q)
                )
            )
            .slice(0, 200);
    }, [statementStudents, stmtStudentSearch]);

    const STATEMENT_ENTRY_LABELS = {
        invoice: { label: 'فاتورة', cls: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700' },
        payment: { label: 'سند قبض', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60' },
        discount: { label: 'خصم / منحة', cls: 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800/60' },
        refund: { label: 'استرداد', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60' },
        credit_note: { label: 'إشعار دائن', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-800/60' },
        void: { label: 'إلغاء', cls: 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60' },
        carry_forward: { label: 'رصيد مرحّل', cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60' },
        adjustment: { label: 'تعديل رسوم', cls: 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60' },
    };

    const statementPdfUrl = useMemo(() => {
        if (!selectedStatementStudent) return '#';
        const params = new URLSearchParams();
        if (filters.statement_year_only === '1' && filters.academic_year_id) {
            params.set('academic_year_id', String(filters.academic_year_id));
        }
        if (filters.from_date) params.set('from_date', String(filters.from_date));
        if (filters.to_date) params.set('to_date', String(filters.to_date));
        const qs = params.toString();
        return route('finance.students.statement.pdf', selectedStatementStudent.id) + (qs ? `?${qs}` : '');
    }, [selectedStatementStudent, filters.statement_year_only, filters.academic_year_id, filters.from_date, filters.to_date]);

    const filteredStatementParents = useMemo(() => {
        const q = stmtParentSearch.trim().toLowerCase();
        if (!q) return statementParents.slice(0, 200);
        return statementParents
            .filter((p) =>
                [p.name, p.username, p.phone].some((val) =>
                    String(val || '').toLowerCase().includes(q)
                )
            )
            .slice(0, 200);
    }, [statementParents, stmtParentSearch]);

    const parentStatementQuery = useMemo(() => {
        const params = new URLSearchParams();
        if (filters.branch_id) params.set('branch_id', String(filters.branch_id));
        if (filters.parent_statement_year_only === '1' && filters.academic_year_id) {
            params.set('parent_statement_year_only', '1');
            params.set('academic_year_id', String(filters.academic_year_id));
        }
        if (filters.from_date) params.set('from_date', String(filters.from_date));
        if (filters.to_date) params.set('to_date', String(filters.to_date));
        const qs = params.toString();
        return qs ? `?${qs}` : '';
    }, [filters.branch_id, filters.parent_statement_year_only, filters.academic_year_id, filters.from_date, filters.to_date]);

    const filteredRemPI = useMemo(() => {
        const q = remPISearch.trim().toLowerCase();
        if (!q) return remPIParents;
        return remPIParents.filter((row) =>
            [
                row.parent_name,
                row.parent_phone,
                ...(row.children || []).flatMap((c) => [c.student_name, c.grade_name]),
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [remPIParents, remPISearch]);

    const filteredRemParents = useMemo(() => {
        const q = remParentSearch.trim().toLowerCase();
        if (!q) return remParents;
        return remParents.filter((row) =>
            [
                row.parent_name,
                row.parent_phone,
                ...(row.children || []).flatMap((c) => [c.student_name, c.username, c.grade_name, c.division_name]),
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [remParents, remParentSearch]);

    const filteredRemInst = useMemo(() => {
        const q = remInstSearch.trim().toLowerCase();
        if (!q) return remInstRows;
        return remInstRows.filter((row) =>
            [
                row.invoice_number,
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
                row.parent_name,
                row.parent_phone,
                row.title,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [remInstRows, remInstSearch]);

    const filteredRemaining = useMemo(() => {
        const q = remainingSearch.trim().toLowerCase();
        if (!q) return remainingStudents;
        return remainingStudents.filter((row) =>
            [
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
                row.parent_name,
                row.parent_phone,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [remainingStudents, remainingSearch]);

    const filteredTuitionRows = useMemo(() => {
        const q = tuitionSearch.trim().toLowerCase();
        if (!q) return tuitionRows;
        return tuitionRows.filter((row) =>
            [
                row.invoice_number,
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
                row.parent_name,
                row.parent_phone,
                row.installment_plan_name,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [tuitionRows, tuitionSearch]);

    const filteredByItemDetails = useMemo(() => {
        const q = byItemSearch.trim().toLowerCase();
        if (!q) return byItemDetails;
        return byItemDetails.filter((row) =>
            [
                row.fee_type_name,
                row.description,
                row.invoice_number,
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [byItemDetails, byItemSearch]);

    const filteredByPaid = useMemo(() => {
        const q = byPaidSearch.trim().toLowerCase();
        if (!q) return byPaidStudents;
        return byPaidStudents.filter((row) =>
            [
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
                row.parent_name,
                row.parent_phone,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [byPaidStudents, byPaidSearch]);

    const filteredCashboxRows = useMemo(() => {
        const q = cashboxSearch.trim().toLowerCase();
        if (!q) return cashboxRows;
        return cashboxRows.filter((row) =>
            [
                row.receipt_number,
                row.student_name,
                row.reference_no,
                row.posting_batch_number,
                row.collector_name,
                getMethodMeta(row.payment_method).label,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [cashboxRows, cashboxSearch]);

    const filteredMovements = useMemo(() => {
        const q = movementsSearch.trim().toLowerCase();
        if (!q) return movementsStudents;
        return movementsStudents.filter((row) =>
            [
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [movementsStudents, movementsSearch]);

    const filteredNonPayers = useMemo(() => {
        const q = nonPayersSearch.trim().toLowerCase();
        if (!q) return nonPayersStudents;
        return nonPayersStudents.filter((row) =>
            [
                row.student_name,
                row.username,
                row.grade_name,
                row.division_name,
                row.parent_name,
                row.parent_phone,
            ].some((val) => String(val || '').toLowerCase().includes(q))
        );
    }, [nonPayersStudents, nonPayersSearch]);

    const submitNonPayersRemind = (e) => {
        e.preventDefault();
        setSendingNonPayersRemind(true);
        router.post(
            route('finance.reports.non-payers.remind'),
            {
                branch_id: filters.branch_id,
                academic_year_id: filters.academic_year_id,
                grade_id: filters.grade_id || null,
                division_id: filters.division_id || null,
                overdue_only: Boolean(filters.overdue_only),
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSendingNonPayersRemind(false);
                    setShowNonPayersRemindModal(false);
                },
            }
        );
    };

    const filteredAgingStudents = useMemo(() => {
        const q = agingSearch.trim().toLowerCase();
        return agingStudents.filter((row) => {
            if (activeBucket !== 'all' && Number(row[activeBucket] || 0) <= 0) return false;
            if (!q) return true;
            return [row.student_name, row.grade_name].some((val) =>
                String(val || '').toLowerCase().includes(q)
            );
        });
    }, [agingStudents, agingSearch, activeBucket]);

    const remindCandidateCount = useMemo(
        () => agingStudents.filter((r) => Number(r.max_days_overdue || 0) >= remindMinDays).length,
        [agingStudents, remindMinDays]
    );

    const submitBulkRemind = (e) => {
        e.preventDefault();
        setSendingRemind(true);
        router.post(
            route('finance.reports.aging.remind'),
            {
                branch_id: filters.branch_id,
                academic_year_id: filters.academic_year_id,
                grade_id: filters.grade_id || null,
                min_days_overdue: remindMinDays,
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSendingRemind(false);
                    setShowRemindModal(false);
                },
            }
        );
    };

    const totalOverdue = Number(agingTotals.total_overdue || 0);
    const totalReceipts = Number(collectionReport?.total_receipts || 0);

    return (
        <AdminLayout activeMenu="التقارير المالية">
            <Head title="التقارير المالية" />

            <div className="space-y-5">
                {/* Flash Banners */}
                {!dismissedFlash && flash?.success && (
                    <div className="flex items-start justify-between gap-3 p-4 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200">
                        <div className="flex items-center gap-2.5 text-sm font-bold">
                            <CheckCircle2 size={18} className="text-emerald-600 dark:text-emerald-400 shrink-0" />
                            <span>{flash.success}</span>
                        </div>
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded-lg hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition-colors"
                        >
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
                        <button
                            type="button"
                            onClick={() => setDismissedFlash(true)}
                            className="p-1 rounded-lg hover:bg-rose-100 dark:hover:bg-rose-900/50 transition-colors"
                        >
                            <X size={16} />
                        </button>
                    </div>
                )}

                {/* Header Card */}
                <div className="erp-page-header">
                    <div className="p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                        <div className="space-y-2">
                            <div className="flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500 dark:text-slate-400">
                                <Link
                                    href={route('finance.payments.index')}
                                    className="inline-flex items-center gap-1 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                >
                                    <ArrowRight size={13} />
                                    المالية وسندات القبض
                                </Link>
                                <span className="text-slate-300 dark:text-slate-700">/</span>
                                <span className="text-slate-800 dark:text-slate-200 font-semibold">التقارير والتحليلات المالية</span>
                            </div>

                            <div className="flex items-start sm:items-center gap-3">
                                <div className="p-2.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-indigo-600 dark:text-indigo-400 border border-slate-200 dark:border-slate-700 shrink-0">
                                    <BarChart3 size={22} />
                                </div>
                                <div>
                                    <h1 className="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight">
                                        التقارير المالية
                                    </h1>
                                    <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                                        تحليل شامل لحركة التحصيل حسب طرق الدفع والمحصلين، وتقرير أعمار الديون والمتأخرات مع التصدير والتذكير الجماعي.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5 shrink-0">
                            {canSwitchBranches && branches.length > 1 && (
                                <div className="relative">
                                    <Building2 size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <FinanceSelect
                                        value={filters.branch_id || ''}
                                        onChange={(e) => applyFilter('branch_id', e.target.value)}
                                        className="pr-9 pl-4 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-sm font-semibold focus:border-slate-500 transition-colors"
                                    >
                                        {branches.map((b) => (
                                            <option key={b.id} value={b.id}>{b.name}</option>
                                        ))}
                                    </FinanceSelect>
                                </div>
                            )}
                        </div>
                    </div>
                </div>

                {/* Standalone Report Tabs Card */}
                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                    {/* Primary Tabs Row */}
                    <div className="flex flex-wrap items-center gap-1.5 p-2 bg-slate-50/70 dark:bg-slate-800/40">
                        {(can.general ?? true) && (
                        <button
                            type="button"
                            onClick={() => navigateTab(lastGeneralTab)}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-md text-xs sm:text-sm font-bold transition-colors ${
                                isGeneralTab
                                    ? 'bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300 border border-teal-200 dark:border-teal-800/70'
                                    : 'text-slate-600 dark:text-slate-400 border border-transparent hover:bg-white dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <PieChart size={15} />
                            <span>التقارير العامة</span>
                            <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                isGeneralTab
                                    ? 'bg-teal-200/70 dark:bg-teal-900/70 text-teal-800 dark:text-teal-200'
                                    : 'bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-200'
                            }`}>
                                {GENERAL_TABS.length}
                            </span>
                        </button>
                        )}
                        <button
                            type="button"
                            onClick={() => navigateTab('collection')}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-md text-xs sm:text-sm font-bold transition-colors ${
                                tab === 'collection'
                                    ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/70'
                                    : 'text-slate-600 dark:text-slate-400 border border-transparent hover:bg-white dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <TrendingUp size={15} />
                            <span>تقرير التحصيل</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => navigateTab('aging')}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-md text-xs sm:text-sm font-bold transition-colors ${
                                tab === 'aging'
                                    ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/70'
                                    : 'text-slate-600 dark:text-slate-400 border border-transparent hover:bg-white dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <AlertTriangle size={15} />
                            <span>أعمار الديون</span>
                        </button>
                        {(can.discounts ?? true) && (
                        <button
                            type="button"
                            onClick={() => navigateTab(lastDiscountTab)}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-md text-xs sm:text-sm font-bold transition-colors ${
                                isDiscountTab
                                    ? 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800/70'
                                    : 'text-slate-600 dark:text-slate-400 border border-transparent hover:bg-white dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Percent size={15} />
                            <span>التخفيضات</span>
                            <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                isDiscountTab
                                    ? 'bg-sky-200/70 dark:bg-sky-900/70 text-sky-800 dark:text-sky-200'
                                    : 'bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-200'
                            }`}>
                                {DISCOUNT_TABS.length}
                            </span>
                        </button>
                        )}
                        {(can.statements ?? true) && (
                        <button
                            type="button"
                            onClick={() => navigateTab(lastStatementTab)}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-md text-xs sm:text-sm font-bold transition-colors ${
                                isStatementTab
                                    ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                    : 'text-slate-600 dark:text-slate-400 border border-transparent hover:bg-white dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <FileSpreadsheet size={15} />
                            <span>الكشوفات المالية</span>
                            <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                isStatementTab
                                    ? 'bg-white/15 text-white'
                                    : 'bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-200'
                            }`}>
                                {STATEMENT_TABS.length}
                            </span>
                        </button>
                        )}
                        {(can.account_statements ?? true) && (
                        <button
                            type="button"
                            onClick={() => navigateTab(lastAccountStatementTab)}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-md text-xs sm:text-sm font-bold transition-colors ${
                                isAccountStatementTab
                                    ? 'bg-indigo-50 dark:bg-indigo-950/40 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800/70'
                                    : 'text-slate-600 dark:text-slate-400 border border-transparent hover:bg-white dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <FileText size={15} />
                            <span>كشوفات الحساب</span>
                            <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                isAccountStatementTab
                                    ? 'bg-indigo-200/70 dark:bg-indigo-900/70 text-indigo-800 dark:text-indigo-200'
                                    : 'bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-200'
                            }`}>
                                {ACCOUNT_STATEMENT_TABS.length}
                            </span>
                        </button>
                        )}
                        {(can.audit ?? true) && (
                        <button
                            type="button"
                            onClick={() => navigateTab(lastAuditTab)}
                            className={`inline-flex items-center gap-2 px-4 py-2 rounded-md text-xs sm:text-sm font-bold transition-colors ${
                                isAuditTab
                                    ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800/70'
                                    : 'text-slate-600 dark:text-slate-400 border border-transparent hover:bg-white dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <ShieldCheck size={15} />
                            <span>الرقابة والإشراف</span>
                            <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                isAuditTab
                                    ? 'bg-rose-200/70 dark:bg-rose-900/70 text-rose-800 dark:text-rose-200'
                                    : 'bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-200'
                            }`}>
                                {AUDIT_TABS.length}
                            </span>
                        </button>
                        )}
                    </div>

                    {/* Sub-tabs for Audit & Executive Reports */}
                    {isAuditTab && (
                        <div className="p-2.5 border-t border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900">
                            <div className="flex flex-wrap gap-1.5">
                                {[
                                    ...(canViewBranchesComparison ? [['branches_comparison', 'مقارنة الفروع التنفيذي', Building2]] : []),
                                    ['voided_refunds', 'السندات الملغاة والمستردات', Ban],
                                    ['transfers_report', 'سندات التحويل', ArrowLeftRight],
                                    ['financial_holds', 'الحجب المالي والاستثناءات', ShieldAlert],
                                ].map(([key, label, Icon]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        onClick={() => navigateTab(key)}
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors border ${
                                            tab === key
                                                ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800/70'
                                                : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'
                                        }`}
                                    >
                                        <Icon size={13} />
                                        <span>{label}</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Sub-tabs for Discounts Reports */}
                    {isDiscountTab && (
                        <div className="p-2.5 border-t border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900">
                            <div className="flex flex-wrap gap-1.5">
                                {[
                                    ['discounts', 'الكشف الشامل للتخفيضات', Percent],
                                    ['discounts_summary', 'كشف التخفيضات مختصر', FileSpreadsheet],
                                    ['discounts_fixed', 'تفصيلي المبالغ المقطوعة', Wallet],
                                    ['discounts_percentage', 'تفصيلي حسب النسب', BarChart3],
                                    ['discounts_variances', 'فوارق تخفيضات النسب', AlertTriangle],
                                    ['discounts_digest_summary', 'خلاصة التخفيضات مختصر', PieChart],
                                    ['discounts_digest_detailed', 'خلاصة التخفيضات تفصيلي', Layers],
                                    ['students_without_discounts', 'الطلاب بدون تخفيضات', UserX],
                                ].map(([key, label, Icon]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        onClick={() => selectDiscountTab(key)}
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                            tab === key
                                                ? key === 'discounts_variances'
                                                    ? 'bg-amber-600 text-white border border-amber-600'
                                                    : 'bg-sky-600 text-white border border-sky-600'
                                                : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                        }`}
                                    >
                                        <Icon size={14} />
                                        <span>{label}</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Sub-tabs for General & Budget Reports */}
                    {isGeneralTab && (
                        <div className="p-2.5 border-t border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900">
                            <div className="flex flex-wrap gap-1.5">
                                {[
                                    ['general', 'الملخص المالي العام', PieChart],
                                    ['general_revenue_budget', 'موازنة الإيرادات (المخطط مقابل الفعلي)', BarChart3],
                                    ['general_cashflow_budget', 'موازنة التدفقات النقدية الشهرية', Calendar],
                                    ['general_discounts_budget', 'موازنة الخصومات والمنح والكفالات', Layers],
                                ].map(([key, label, Icon]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        onClick={() => selectGeneralTab(key)}
                                        className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                            tab === key
                                                ? 'bg-teal-600 text-white border border-teal-600'
                                                : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                        }`}
                                    >
                                        <Icon size={14} />
                                        <span>{label}</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                    )}

                    {/* Sub-tabs for Financial Statements */}
                    {isStatementTab && (
                        <div className="p-2.5 border-t border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900">
                            <div className="flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('non_payers')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'non_payers'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <UserX size={14} />
                                    <span>لم يدفعوا نهائياً</span>
                                    {nonPayersReport !== null && nonPayersReport !== undefined && (
                                        <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                            tab === 'non_payers'
                                                ? 'bg-white/15 text-white'
                                                : 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300'
                                        }`}>
                                            {nonPayersStudents.length}
                                        </span>
                                    )}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('movements')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'movements'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <ListOrdered size={14} />
                                    <span>إجمالي حركة الطلاب</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('cashbox')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'cashbox'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Wallet size={14} />
                                    <span>حركة الصندوق</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('by_paid')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'by_paid'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <CreditCard size={14} />
                                    <span>حسب المدفوع</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('by_item')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'by_item'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Layers size={14} />
                                    <span>حسب البند</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('tuition_details')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'tuition_details'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <FileSpreadsheet size={14} />
                                    <span>تفصيلي الرسوم</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('remaining')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'remaining'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Clock size={14} />
                                    <span>المتبقي من الرسوم</span>
                                    {remainingFeesReport !== null && remainingFeesReport !== undefined && (
                                        <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                            tab === 'remaining'
                                                ? 'bg-white/15 text-white'
                                                : 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300'
                                        }`}>
                                            {remainingStudents.length}
                                        </span>
                                    )}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('remaining_installments')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'remaining_installments'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Calendar size={14} />
                                    <span>المتبقي أقساط</span>
                                    {remainingInstallmentsReport !== null && remainingInstallmentsReport !== undefined && (
                                        <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                            tab === 'remaining_installments'
                                                ? 'bg-white/15 text-white'
                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'
                                        }`}>
                                            {remInstRows.length}
                                        </span>
                                    )}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('remaining_parent')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'remaining_parent'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Users size={14} />
                                    <span>المتبقي ولي أمر</span>
                                    {remainingByParentReport !== null && remainingByParentReport !== undefined && (
                                        <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                            tab === 'remaining_parent'
                                                ? 'bg-white/15 text-white'
                                                : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'
                                        }`}>
                                            {remParents.length}
                                        </span>
                                    )}
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('remaining_parent_installments')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'remaining_parent_installments'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Calendar size={14} />
                                    <span>المتبقي ولي أمر أقساط</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectStatementTab('missing_fees')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'missing_fees'
                                            ? 'bg-slate-900 dark:bg-slate-700 text-white border border-slate-900 dark:border-slate-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <AlertCircle size={14} />
                                    <span>بدون بنود رسوم</span>
                                    <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums ${
                                        tab === 'missing_fees'
                                            ? 'bg-white/15 text-white'
                                            : 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300'
                                    }`}>
                                        {missingRows.length}
                                    </span>
                                </button>
                            </div>
                        </div>
                    )}

                    {/* Sub-tabs for Account Statements */}
                    {isAccountStatementTab && (
                        <div className="p-2.5 border-t border-slate-200 dark:border-slate-700/80 bg-white dark:bg-slate-900">
                            <div className="flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    onClick={() => selectAccountStatementTab('account_statements')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'account_statements'
                                            ? 'bg-indigo-600 text-white border border-indigo-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <User size={14} />
                                    <span>كشف حساب طالب</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectAccountStatementTab('parent_statement')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'parent_statement'
                                            ? 'bg-indigo-600 text-white border border-indigo-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Users size={14} />
                                    <span>كشف حساب ولي أمر موحد</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectAccountStatementTab('batch_statements')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'batch_statements'
                                            ? 'bg-indigo-600 text-white border border-indigo-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Printer size={14} />
                                    <span>كشوفات جماعية لصف/شعبة</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectAccountStatementTab('credit_balances')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'credit_balances'
                                            ? 'bg-indigo-600 text-white border border-indigo-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Wallet size={14} />
                                    <span>الأرصدة الدائنة والفوائض</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectAccountStatementTab('collector_statement')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'collector_statement'
                                            ? 'bg-indigo-600 text-white border border-indigo-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Receipt size={14} />
                                    <span>عهدة المحصّل / الصندوق</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => selectAccountStatementTab('bank_statement')}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors ${
                                        tab === 'bank_statement'
                                            ? 'bg-indigo-600 text-white border border-indigo-600'
                                            : 'text-slate-600 dark:text-slate-400 border border-slate-200/70 dark:border-slate-700/70 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white'
                                    }`}
                                >
                                    <Landmark size={14} />
                                    <span>كشف حساب البنوك</span>
                                </button>
                                <Link
                                    href={route('finance.sponsors.index', {
                                        tab: 'summary',
                                        branch_id: filters.branch_id,
                                        academic_year_id: filters.academic_year_id,
                                    })}
                                    className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold text-teal-700 dark:text-teal-300 border border-teal-200 dark:border-teal-800/70 bg-teal-50/70 dark:bg-teal-950/30 hover:bg-teal-100 transition-colors"
                                >
                                    <Building2 size={14} />
                                    <span>كشف حساب الجهات المانحة</span>
                                </Link>
                            </div>
                        </div>
                    )}
                </div>

                {tabLoading && (
                    <div className="flex items-center gap-2 px-4 py-2 rounded-lg bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300">
                        <RefreshCw size={14} className="animate-spin text-indigo-600 dark:text-indigo-400" />
                        <span>جارٍ تحميل بيانات التقرير...</span>
                    </div>
                )}

                {/* Contextual Filters Card */}
                {!isDiscountTab && (
                <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200/70 dark:border-slate-800 space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                            <Filter size={14} className="text-indigo-500" />
                            <span>
                                {tab === 'general'
                                    ? 'معايير الملخص المالي العام'
                                    : tab === 'general_revenue_budget'
                                        ? 'معايير موازنة الإيرادات'
                                        : tab === 'general_cashflow_budget'
                                            ? 'معايير موازنة التدفقات النقدية الشهرية'
                                            : tab === 'general_discounts_budget'
                                                ? 'معايير موازنة الخصومات والمنح والكفالات'
                                                : tab === 'batch_statements'
                                                    ? 'معايير الكشوفات الجماعية لصف / شعبة'
                                                    : tab === 'credit_balances'
                                                        ? 'معايير كشف الأرصدة الدائنة والفوائض'
                                                        : tab === 'collector_statement'
                                                            ? 'معايير كشف حساب المحصّل وعهدة الصندوق'
                                                            : tab === 'bank_statement'
                                                                ? 'معايير كشف حساب البنوك والمطابقة البنكية'
                                                                : tab === 'collection'
                                                                    ? 'معايير تقرير التحصيل'
                                    : tab === 'aging'
                                        ? 'معايير تقرير أعمار الديون'
                                        : tab === 'non_payers'
                                            ? 'معايير كشف الطلاب الذين لم يدفعوا نهائياً'
                                            : tab === 'movements'
                                                ? 'معايير تقرير إجمالي حركة الطلاب'
                                                : tab === 'cashbox'
                                                    ? 'معايير تقرير حركة الصندوق'
                                                    : tab === 'by_paid'
                                                        ? 'معايير كشف الطلاب حسب المدفوع'
                                                        : tab === 'by_item'
                                                            ? 'معايير كشف الرسوم حسب البند'
                                                            : tab === 'tuition_details'
                                                                ? 'معايير الكشف التفصيلي للرسوم الدراسية'
                                                                : tab === 'remaining'
                                                                    ? 'معايير كشف المتبقي من الرسوم'
                                                                    : tab === 'remaining_installments'
                                                                        ? 'معايير كشف المتبقي من الرسوم (أقساط)'
                                                                        : tab === 'remaining_parent'
                                                                            ? 'معايير كشف المتبقي من الرسوم حسب ولي الأمر'
                                                                            : tab === 'remaining_parent_installments'
                                                                                ? 'معايير كشف المتبقي لولي الأمر موزّعاً على الأقساط'
                                                                                : tab === 'missing_fees'
                                                                                    ? 'معايير كشف الطلاب بدون بنود الرسوم الدراسية'
                                                                                    : tab === 'parent_statement'
                                                                                        ? 'معايير كشف حساب ولي الأمر الموحّد'
                                                                                        : 'معايير كشف حساب الطالب'}
                            </span>
                        </div>
                        {(tab === 'general' || tab === 'collection' || tab === 'movements' || tab === 'cashbox') && (filters.from_date || filters.to_date) && (
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-600 dark:text-slate-300 font-mono">
                                <Calendar size={12} className="text-slate-400" />
                                {filters.from_date || '...'} ← {filters.to_date || '...'}
                            </span>
                        )}
                    </div>

                    {tab === 'general' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ (للتحصيل والاستردادات)</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ (للتحصيل والاستردادات)</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                />
                            </div>
                        </div>
                    ) : tab === 'bank_statement' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">اسم البنك</label>
                                <FinanceSelect
                                    value={filters.bank_name || ''}
                                    onChange={(e) => applyFilter('bank_name', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    <option value="">جميع البنوك</option>
                                    {(setting?.bank_accounts || [])
                                        .filter((a) => a && String(a.bank_name || '').trim() !== '')
                                        .map((a, i) => (
                                            <option key={i} value={a.bank_name}>{a.bank_name}</option>
                                        ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">طريقة الدفع</label>
                                <FinanceSelect
                                    value={filters.payment_method || ''}
                                    onChange={(e) => applyFilter('payment_method', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    <option value="">كل الطرق البنكية</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="cheque">شيك</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                />
                            </div>
                        </div>
                    ) : tab === 'collector_statement' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">المحصّل / أمين الصندوق</label>
                                <FinanceSelect
                                    value={filters.received_by || ''}
                                    onChange={(e) => applyFilter('received_by', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    <option value="">جميع المحصلين</option>
                                    {collectors.map((c) => (
                                        <option key={c.id} value={c.id}>{c.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                />
                            </div>
                        </div>
                    ) : (tab === 'batch_statements' || tab === 'credit_balances') ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            {tab === 'batch_statements' && (
                                <label className="inline-flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-300 pb-2 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={filters.batch_with_balance_only === '1'}
                                        onChange={(e) => applyFilter('batch_with_balance_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300"
                                    />
                                    <span>ذوو الرصيد المتبقي فقط</span>
                                </label>
                            )}
                        </div>
                    ) : (tab === 'general_revenue_budget' || tab === 'general_cashflow_budget' || tab === 'general_discounts_budget') ? (
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                        </div>
                    ) : tab === 'collection' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">طريقة الدفع</label>
                                <FinanceSelect
                                    value={filters.payment_method || ''}
                                    onChange={(e) => applyFilter('payment_method', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                >
                                    <option value="">كل الطرق</option>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">المحصّل</label>
                                <FinanceSelect
                                    value={filters.received_by || ''}
                                    onChange={(e) => applyFilter('received_by', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                >
                                    <option value="">كل المحصلين</option>
                                    {collectors.map((c) => (
                                        <option key={c.id} value={c.id}>{c.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                        </div>
                    ) : tab === 'aging' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <div className="w-full px-3.5 py-2 rounded-md bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200/70 dark:border-rose-800/60 text-xs font-bold text-rose-700 dark:text-rose-300 flex items-center justify-between">
                                    <span>عدد الطلاب المتأخرين</span>
                                    <span className="text-sm font-extrabold tabular-nums">{agingStudents.length} طالب</span>
                                </div>
                            </div>
                        </div>
                    ) : tab === 'non_payers' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2.5 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.overdue_only)}
                                        onChange={(e) => applyFilter('overdue_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>فقط من لديهم أقساط متأخرة</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'movements' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.non_zero_only)}
                                        onChange={(e) => applyFilter('non_zero_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>إخفاء الرصيد الصفري</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'cashbox' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">طريقة الدفع</label>
                                <FinanceSelect
                                    value={filters.payment_method || ''}
                                    onChange={(e) => applyFilter('payment_method', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الطرق</option>
                                    <option value="cash">نقدي</option>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                    <option value="cheque">شيك</option>
                                    <option value="online">إلكتروني</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">أمين الصندوق / المحصّل</label>
                                <FinanceSelect
                                    value={filters.received_by || ''}
                                    onChange={(e) => applyFilter('received_by', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">الجميع</option>
                                    {collectors.map((c) => (
                                        <option key={c.id} value={c.id}>{c.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={filters.include_drafts !== '0'}
                                        onChange={(e) => applyFilter('include_drafts', e.target.checked ? '1' : '0')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>إظهار المسودات غير المرحّلة</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'by_paid' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">حالة السداد</label>
                                <FinanceSelect
                                    value={filters.paid_status || ''}
                                    onChange={(e) => applyFilter('paid_status', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">الكل</option>
                                    <option value="full">سداد كامل</option>
                                    <option value="partial">سداد جزئي</option>
                                    <option value="none">لم يدفع</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">المدفوع من</label>
                                <input
                                    type="number"
                                    min="0"
                                    step="any"
                                    value={filters.min_paid || ''}
                                    onChange={(e) => applyFilter('min_paid', e.target.value)}
                                    placeholder="0"
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm tabular-nums focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">المدفوع إلى</label>
                                <input
                                    type="number"
                                    min="0"
                                    step="any"
                                    value={filters.max_paid || ''}
                                    onChange={(e) => applyFilter('max_paid', e.target.value)}
                                    placeholder="الكل"
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm tabular-nums focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الترتيب</label>
                                <FinanceSelect
                                    value={filters.sort_dir || 'desc'}
                                    onChange={(e) => applyFilter('sort_dir', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="desc">الأعلى سداداً أولاً</option>
                                    <option value="asc">الأقل سداداً أولاً</option>
                                </FinanceSelect>
                            </div>
                        </div>
                    ) : tab === 'by_item' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">بند الرسم</label>
                                <FinanceSelect
                                    value={filters.fee_type_id || ''}
                                    onChange={(e) => applyFilter('fee_type_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">جميع البنود</option>
                                    {feeTypes.map((ft) => (
                                        <option key={ft.id} value={ft.id}>{ft.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                        </div>
                    ) : tab === 'tuition_details' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">حالة الفاتورة</label>
                                <FinanceSelect
                                    value={filters.invoice_status || ''}
                                    onChange={(e) => applyFilter('invoice_status', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">الكل (غير الملغاة)</option>
                                    <option value="issued">صادرة</option>
                                    <option value="partial">مدفوعة جزئياً</option>
                                    <option value="paid">مدفوعة</option>
                                    <option value="overdue">متأخرة</option>
                                    <option value="draft">مسودة</option>
                                </FinanceSelect>
                            </div>
                        </div>
                    ) : tab === 'remaining' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">أقل مبلغ متبقٍ</label>
                                <input
                                    type="number"
                                    min="0"
                                    step="any"
                                    value={filters.min_remaining || ''}
                                    onChange={(e) => applyFilter('min_remaining', e.target.value)}
                                    placeholder="0"
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm tabular-nums focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الترتيب</label>
                                <FinanceSelect
                                    value={filters.remaining_sort_dir || 'desc'}
                                    onChange={(e) => applyFilter('remaining_sort_dir', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="desc">الأعلى متبقياً أولاً</option>
                                    <option value="asc">الأقل متبقياً أولاً</option>
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.remaining_overdue_only)}
                                        onChange={(e) => applyFilter('remaining_overdue_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>المتأخرون فقط</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'remaining_installments' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">رقم القسط</label>
                                <FinanceSelect
                                    value={filters.inst_number || ''}
                                    onChange={(e) => applyFilter('inst_number', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الأقساط</option>
                                    {remInstNumbers.map((num) => (
                                        <option key={num} value={num}>القسط {num}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">استحقاق من</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.due_from || ''}
                                    onChange={(e) => applyFilter('due_from', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">استحقاق إلى</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.due_to || ''}
                                    onChange={(e) => applyFilter('due_to', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.inst_overdue_only)}
                                        onChange={(e) => applyFilter('inst_overdue_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>المتأخرة فقط</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'remaining_parent' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">أقل مبلغ متبقٍ</label>
                                <input
                                    type="number"
                                    min="0"
                                    step="any"
                                    value={filters.parent_min_remaining || ''}
                                    onChange={(e) => applyFilter('parent_min_remaining', e.target.value)}
                                    placeholder="0"
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm tabular-nums focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الترتيب</label>
                                <FinanceSelect
                                    value={filters.parent_sort_dir || 'desc'}
                                    onChange={(e) => applyFilter('parent_sort_dir', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="desc">الأعلى متبقياً أولاً</option>
                                    <option value="asc">الأقل متبقياً أولاً</option>
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.parent_overdue_only)}
                                        onChange={(e) => applyFilter('parent_overdue_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>المتأخرون فقط</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'remaining_parent_installments' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الترتيب</label>
                                <FinanceSelect
                                    value={filters.pi_sort_dir || 'desc'}
                                    onChange={(e) => applyFilter('pi_sort_dir', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="desc">الأعلى متبقياً أولاً</option>
                                    <option value="asc">الأقل متبقياً أولاً</option>
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.pi_overdue_only)}
                                        onChange={(e) => applyFilter('pi_overdue_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>الأقساط المتأخرة فقط</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'missing_fees' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">العام الدراسي</label>
                                <FinanceSelect
                                    value={filters.academic_year_id || ''}
                                    onChange={(e) => applyFilter('academic_year_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    {academicYears.map((y) => (
                                        <option key={y.id} value={y.id}>{y.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">البند المفحوص</label>
                                <FinanceSelect
                                    value={filters.missing_fee_type_id || ''}
                                    onChange={(e) => applyFilter('missing_fee_type_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">بدون أي بند رسوم</option>
                                    {feeTypes.map((ft) => (
                                        <option key={ft.id} value={ft.id}>بدون بند: {ft.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الصف الدراسي</label>
                                <FinanceSelect
                                    value={filters.grade_id || ''}
                                    onChange={(e) => applyFilter('grade_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الصفوف</option>
                                    {grades.map((g) => (
                                        <option key={g.id} value={g.id}>{g.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الشعبة</label>
                                <FinanceSelect
                                    value={filters.division_id || ''}
                                    onChange={(e) => applyFilter('division_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">كل الشعب</option>
                                    {divisions.map((d) => (
                                        <option key={d.id} value={d.id}>{d.name}</option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.missing_transport_only)}
                                        onChange={(e) => applyFilter('missing_transport_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>مشتركو النقل فقط</span>
                                </label>
                            </div>
                        </div>
                    ) : tab === 'account_statements' ? (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">ابحث عن الطالب</label>
                                <input
                                    type="text"
                                    value={stmtStudentSearch}
                                    onChange={(e) => setStmtStudentSearch(e.target.value)}
                                    placeholder="الاسم أو الرقم الأكاديمي..."
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">الطالب</label>
                                <FinanceSelect
                                    value={filters.statement_student_id || ''}
                                    onChange={(e) => applyFilter('statement_student_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">اختر طالباً ({filteredStatementStudents.length})...</option>
                                    {filteredStatementStudents.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name} ({s.grade_name} - {s.username})
                                        </option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.statement_year_only)}
                                        onChange={(e) => applyFilter('statement_year_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>حركات العام الحالي فقط</span>
                                </label>
                            </div>
                        </div>
                    ) : (
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">ابحث عن ولي الأمر</label>
                                <input
                                    type="text"
                                    value={stmtParentSearch}
                                    onChange={(e) => setStmtParentSearch(e.target.value)}
                                    placeholder="الاسم أو رقم الجوال..."
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">ولي الأمر</label>
                                <FinanceSelect
                                    value={filters.statement_parent_id || ''}
                                    onChange={(e) => applyFilter('statement_parent_id', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                >
                                    <option value="">اختر ولي أمر ({filteredStatementParents.length})...</option>
                                    {filteredStatementParents.map((p) => (
                                        <option key={p.id} value={p.id}>
                                            {p.name} ({p.children_count} {p.children_count === 1 ? 'ابن' : 'أبناء'})
                                        </option>
                                    ))}
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">من تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.from_date || ''}
                                    onChange={(e) => applyFilter('from_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div>
                                <label className="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">إلى تاريخ</label>
                                <FinanceDateInput
                                    type="date"
                                    value={filters.to_date || ''}
                                    onChange={(e) => applyFilter('to_date', e.target.value)}
                                    className="w-full rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 px-3 py-2 text-sm focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                />
                            </div>
                            <div className="flex items-end">
                                <label className="w-full flex items-center gap-2 px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        checked={Boolean(filters.parent_statement_year_only)}
                                        onChange={(e) => applyFilter('parent_statement_year_only', e.target.checked ? '1' : '')}
                                        className="rounded border-slate-300 text-slate-800 focus:ring-slate-500"
                                    />
                                    <span>حركات العام الحالي فقط</span>
                                </label>
                            </div>
                        </div>
                    )}
                </div>
                )}

                {/* ==================== TAB 1: COLLECTION REPORT ==================== */}
                {tab === 'collection' && (
                    <div className="space-y-5">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-bold text-slate-500 dark:text-slate-400">
                                إجمالي العمليات المرحّلة: <strong className="text-slate-800 dark:text-white tabular-nums">{payments.length}</strong> سند
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.collection.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.collection.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200/70 dark:border-slate-800">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المقبوضات</p>
                                        <p className="text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.total_receipts, symbol)}
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-md bg-emerald-50 dark:bg-emerald-900/25 text-emerald-600 dark:text-emerald-400">
                                        <TrendingUp size={20} />
                                    </div>
                                </div>
                            </div>

                            <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200/70 dark:border-slate-800">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الاستردادات</p>
                                        <p className="text-2xl font-extrabold text-rose-600 dark:text-rose-400 mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.total_refunds, symbol)}
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-md bg-rose-50 dark:bg-rose-900/25 text-rose-600 dark:text-rose-400">
                                        <TrendingDown size={20} />
                                    </div>
                                </div>
                            </div>

                            <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200/70 dark:border-slate-800">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إشعارات الدائن</p>
                                        <p className="text-2xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.total_credit_notes, symbol)}
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-md bg-indigo-50 dark:bg-indigo-900/25 text-indigo-600 dark:text-indigo-400">
                                        <FileText size={20} />
                                    </div>
                                </div>
                            </div>

                            <div className="bg-slate-900 dark:bg-slate-800 border border-slate-800 dark:border-slate-700 p-5 rounded-lg text-white">
                                <div className="flex items-start justify-between gap-3">
                                    <div>
                                        <p className="text-xs font-bold text-slate-300">صافي التحصيل الفعلي</p>
                                        <p className="text-2xl font-extrabold text-white mt-1.5 tabular-nums">
                                            {fmt(collectionReport?.net_collected, symbol)}
                                        </p>
                                        <p className="text-[11px] text-emerald-300 font-semibold mt-1">
                                            بعد خصم الاستردادات
                                        </p>
                                    </div>
                                    <div className="p-2.5 rounded-md bg-white/10 text-emerald-300">
                                        <Wallet size={20} />
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Breakdowns: By Method & By Collector */}
                        {(byMethod.length > 0 || byCollector.length > 0) && (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                {/* Payment Methods Breakdown */}
                                <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200/70 dark:border-slate-800 space-y-4">
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-2">
                                            <PieChart size={16} className="text-emerald-600 dark:text-emerald-400" />
                                            <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">التوزيع حسب طريقة الدفع</h3>
                                        </div>
                                        <span className="text-[11px] font-bold text-slate-400">{byMethod.length} طرق</span>
                                    </div>

                                    {byMethod.length === 0 ? (
                                        <p className="text-xs text-slate-400 py-4 text-center">لا توجد بيانات في هذه الفترة</p>
                                    ) : (
                                        <div className="space-y-3.5">
                                            {byMethod.map((row) => {
                                                const meta = getMethodMeta(row.method);
                                                const Icon = meta.Icon;
                                                const share = pct(row.total, totalReceipts);
                                                return (
                                                    <div key={row.method} className="space-y-1.5">
                                                        <div className="flex items-center justify-between gap-2 text-xs">
                                                            <div className="flex items-center gap-2">
                                                                <span className={`p-1.5 rounded-lg ${meta.soft}`}>
                                                                    <Icon size={13} />
                                                                </span>
                                                                <span className="font-bold text-slate-800 dark:text-slate-100">{meta.label}</span>
                                                                <span className="text-[11px] text-slate-400 tabular-nums">({row.count} سند)</span>
                                                            </div>
                                                            <div className="flex items-center gap-2">
                                                                <span className="font-extrabold text-slate-900 dark:text-white tabular-nums">{fmt(row.total, symbol)}</span>
                                                                <span className="text-[11px] font-bold text-slate-400 w-11 text-left tabular-nums">{share}%</span>
                                                            </div>
                                                        </div>
                                                        <div className="h-2 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                            <div
                                                                className={`h-full rounded ${meta.color} transition-all duration-500`}
                                                                style={{ width: `${share}%` }}
                                                            />
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>

                                {/* Collectors Breakdown */}
                                <div className="bg-white dark:bg-slate-900 p-5 rounded-lg border border-slate-200/70 dark:border-slate-800 space-y-4">
                                    <div className="flex items-center justify-between">
                                        <div className="flex items-center gap-2">
                                            <Users size={16} className="text-indigo-600 dark:text-indigo-400" />
                                            <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">أداء المحصلين</h3>
                                        </div>
                                        <span className="text-[11px] font-bold text-slate-400">{byCollector.length} محصلين</span>
                                    </div>

                                    {byCollector.length === 0 ? (
                                        <p className="text-xs text-slate-400 py-4 text-center">لا توجد بيانات في هذه الفترة</p>
                                    ) : (
                                        <div className="space-y-3.5">
                                            {byCollector.slice(0, 6).map((c, idx) => {
                                                const share = pct(c.total, totalReceipts);
                                                return (
                                                    <div key={c.collector_id ?? idx} className="space-y-1.5">
                                                        <div className="flex items-center justify-between gap-2 text-xs">
                                                            <div className="flex items-center gap-2 min-w-0">
                                                                <span className="inline-flex items-center justify-center w-6 h-6 rounded bg-indigo-50 dark:bg-indigo-900/35 text-indigo-700 dark:text-indigo-300 text-[11px] font-extrabold shrink-0">
                                                                    {idx + 1}
                                                                </span>
                                                                <span className="font-bold text-slate-800 dark:text-slate-100 truncate">{c.collector_name}</span>
                                                                <span className="text-[11px] text-slate-400 tabular-nums shrink-0">({c.count})</span>
                                                            </div>
                                                            <div className="flex items-center gap-2 shrink-0">
                                                                <span className="font-extrabold text-slate-900 dark:text-white tabular-nums">{fmt(c.total, symbol)}</span>
                                                                <span className="text-[11px] font-bold text-slate-400 w-11 text-left tabular-nums">{share}%</span>
                                                            </div>
                                                        </div>
                                                        <div className="h-2 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                            <div
                                                                className="h-full rounded bg-indigo-500 transition-all duration-500"
                                                                style={{ width: `${share}%` }}
                                                            />
                                                        </div>
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* Collection Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200/70 dark:border-slate-800 overflow-hidden">
                            <div className="p-4 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Receipt size={16} className="text-emerald-600 dark:text-emerald-400" />
                                    <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">
                                        تفاصيل السندات والحركات
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-600 dark:text-slate-300 tabular-nums">
                                        {filteredPayments.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-64">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={collectionSearch}
                                        onChange={(e) => setCollectionSearch(e.target.value)}
                                        placeholder="بحث برقم السند أو الطالب..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-all"
                                    />
                                    {collectionSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setCollectionSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3.5 whitespace-nowrap">رقم السند</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">التاريخ</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الطالب</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">النوع</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">طريقة الدفع</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">المبلغ</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">المحصّل</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredPayments.length === 0 ? (
                                            <tr>
                                                <td colSpan={7} className="text-center py-14 px-4">
                                                    <div className="flex flex-col items-center gap-2.5">
                                                        <div className="p-3.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-400">
                                                            <FileSpreadsheet size={28} />
                                                        </div>
                                                        <p className="text-sm font-bold text-slate-600 dark:text-slate-300">
                                                            لا توجد سندات مطابقة للفلاتر المحددة
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredPayments.map((p) => {
                                                const meta = getMethodMeta(p.payment_method);
                                                const MethodIcon = meta.Icon;
                                                const isRefund = p.direction === 'refund';
                                                return (
                                                    <tr key={p.id} className="hover:bg-slate-50/90 dark:hover:bg-slate-800/40 transition-colors">
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <div className="font-extrabold font-mono text-[13px] text-slate-900 dark:text-white">
                                                                {p.receipt_number}
                                                            </div>
                                                            {p.reference_no && (
                                                                <div className="text-[10px] font-mono text-slate-400">#{p.reference_no}</div>
                                                            )}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap font-mono text-xs text-slate-600 dark:text-slate-300 tabular-nums">
                                                            {String(p.payment_date || '').slice(0, 10) || '—'}
                                                        </td>
                                                        <td className="px-4 py-3 font-semibold text-slate-800 dark:text-slate-100">
                                                            {p.student?.user?.name || '—'}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <DirectionBadge direction={p.direction} />
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <span className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold ${meta.soft}`}>
                                                                <MethodIcon size={12} />
                                                                {meta.label}
                                                            </span>
                                                        </td>
                                                        <td className={`px-4 py-3 whitespace-nowrap font-extrabold tabular-nums ${isRefund ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-700 dark:text-emerald-400'}`}>
                                                            {isRefund ? '-' : ''}{fmt(p.amount, symbol)}
                                                        </td>
                                                        <td className="px-4 py-3 whitespace-nowrap">
                                                            <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300">
                                                                <User size={13} className="text-slate-400" />
                                                                {p.received_by?.name || '—'}
                                                            </span>
                                                        </td>
                                                    </tr>
                                                );
                                            })
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 2: AGING REPORT ==================== */}
                {tab === 'aging' && (
                    <div className="space-y-5">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <FinanceSelect
                                    value={remindMinDays}
                                    onChange={(e) => setRemindMinDays(Number(e.target.value))}
                                    className="rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 py-2 text-xs font-bold focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                                >
                                    <option value={1}>كل المتأخرين (+1 يوم)</option>
                                    <option value={30}>المتأخرين +30 يوم</option>
                                    <option value={60}>المتأخرين +60 يوم</option>
                                    <option value={90}>المتأخرين +90 يوم</option>
                                </FinanceSelect>
                                {(can.send_reminders ?? false) && (
                                <button
                                    type="button"
                                    onClick={() => setShowRemindModal(true)}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors"
                                >
                                    <Bell size={14} />
                                    تذكير جماعي ({remindCandidateCount})
                                </button>
                                )}
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.aging.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.aging.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* Interactive Aging Bucket KPIs */}
                        <div className="grid grid-cols-2 lg:grid-cols-5 gap-3.5">
                            {[
                                { key: 'bucket_0_30', label: '0 - 30 يوم', val: agingTotals.bucket_0_30, bar: 'bg-sky-500', text: 'text-sky-700 dark:text-sky-400', ring: 'border-sky-400 ring-2 ring-sky-400/25' },
                                { key: 'bucket_31_60', label: '31 - 60 يوم', val: agingTotals.bucket_31_60, bar: 'bg-amber-500', text: 'text-amber-700 dark:text-amber-400', ring: 'border-amber-400 ring-2 ring-amber-400/25' },
                                { key: 'bucket_61_90', label: '61 - 90 يوم', val: agingTotals.bucket_61_90, bar: 'bg-orange-500', text: 'text-orange-700 dark:text-orange-400', ring: 'border-orange-400 ring-2 ring-orange-400/25' },
                                { key: 'bucket_over_90', label: 'أكثر من 90 يوم', val: agingTotals.bucket_over_90, bar: 'bg-rose-600', text: 'text-rose-600 dark:text-rose-400', ring: 'border-rose-400 ring-2 ring-rose-400/25' },
                            ].map((b) => {
                                const share = pct(b.val, totalOverdue);
                                const isActive = activeBucket === b.key;
                                return (
                                    <button
                                        key={b.key}
                                        type="button"
                                        onClick={() => setActiveBucket(isActive ? 'all' : b.key)}
                                        className={`text-right bg-white dark:bg-slate-900 p-4 rounded-lg border transition-all ${
                                            isActive ? b.ring : 'border-slate-200/70 dark:border-slate-800'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">{b.label}</p>
                                            <span className="text-[11px] font-bold text-slate-400 tabular-nums">{share}%</span>
                                        </div>
                                        <p className={`text-lg font-extrabold mt-1.5 tabular-nums ${b.text}`}>
                                            {fmt(b.val, symbol)}
                                        </p>
                                        <div className="h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden mt-2.5">
                                            <div className={`h-full rounded ${b.bar}`} style={{ width: `${share}%` }} />
                                        </div>
                                    </button>
                                );
                            })}

                            <button
                                type="button"
                                onClick={() => setActiveBucket('all')}
                                className={`col-span-2 lg:col-span-1 text-right bg-rose-600 dark:bg-rose-700 border border-rose-700 dark:border-rose-600 p-4 rounded-lg text-white hover:bg-rose-700 dark:hover:bg-rose-600 transition-colors ${
                                    activeBucket === 'all' ? 'ring-2 ring-rose-400/40' : ''
                                }`}
                            >
                                <p className="text-xs font-bold text-rose-100">إجمالي المتأخرات</p>
                                <p className="text-xl font-extrabold mt-1.5 tabular-nums">{fmt(totalOverdue, symbol)}</p>
                                <p className="text-[11px] text-rose-100/90 font-semibold mt-1.5 tabular-nums">
                                    {agingStudents.length} طالب متأخر
                                </p>
                            </button>
                        </div>

                        {/* Stacked Visual Distribution Bar */}
                        {totalOverdue > 0 && (
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200/70 dark:border-slate-800 space-y-2.5">
                                <div className="flex items-center justify-between text-xs font-extrabold text-slate-700 dark:text-slate-200">
                                    <span>توزيع أعمار الديون</span>
                                    {activeBucket !== 'all' && (
                                        <button
                                            type="button"
                                            onClick={() => setActiveBucket('all')}
                                            className="inline-flex items-center gap-1 text-rose-600 dark:text-rose-400 hover:underline text-[11px]"
                                        >
                                            <RotateCcw size={12} />
                                            إظهار كل الشرائح
                                        </button>
                                    )}
                                </div>
                                <div className="h-3.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden flex">
                                    <div className="bg-sky-500 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_0_30, totalOverdue)}%` }} title={`0-30 يوم: ${pct(agingTotals.bucket_0_30, totalOverdue)}%`} />
                                    <div className="bg-amber-500 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_31_60, totalOverdue)}%` }} title={`31-60 يوم: ${pct(agingTotals.bucket_31_60, totalOverdue)}%`} />
                                    <div className="bg-orange-500 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_61_90, totalOverdue)}%` }} title={`61-90 يوم: ${pct(agingTotals.bucket_61_90, totalOverdue)}%`} />
                                    <div className="bg-rose-600 h-full transition-all duration-500" style={{ width: `${pct(agingTotals.bucket_over_90, totalOverdue)}%` }} title={`+90 يوم: ${pct(agingTotals.bucket_over_90, totalOverdue)}%`} />
                                </div>
                                <div className="flex flex-wrap items-center gap-4 text-[11px] font-semibold text-slate-500 dark:text-slate-400">
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded bg-sky-500" /> 0-30 يوم</span>
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded bg-amber-500" /> 31-60 يوم</span>
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded bg-orange-500" /> 61-90 يوم</span>
                                    <span className="inline-flex items-center gap-1.5"><span className="w-2.5 h-2.5 rounded bg-rose-600" /> +90 يوم</span>
                                </div>
                            </div>
                        )}

                        {/* Aging Students Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200/70 dark:border-slate-800 overflow-hidden">
                            <div className="p-4 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <AlertTriangle size={16} className="text-rose-600 dark:text-rose-400" />
                                    <h3 className="text-sm font-extrabold text-slate-900 dark:text-white">
                                        تفاصيل متأخرات الطلاب
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-rose-50 dark:bg-rose-900/30 text-[11px] font-bold text-rose-700 dark:text-rose-300 tabular-nums">
                                        {filteredAgingStudents.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-64">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={agingSearch}
                                        onChange={(e) => setAgingSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب أو الصف..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-rose-500/20 focus:border-rose-500 transition-all"
                                    />
                                    {agingSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setAgingSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200/70 dark:border-slate-800 text-xs font-extrabold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الطالب</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الصف</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">0-30</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">31-60</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">61-90</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">+90</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap">الإجمالي</th>
                                            <th className="px-4 py-3.5 whitespace-nowrap text-center">أقصى تأخير</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredAgingStudents.length === 0 ? (
                                            <tr>
                                                <td colSpan={8} className="text-center py-14 px-4">
                                                    <div className="flex flex-col items-center gap-2.5">
                                                        <div className="p-3.5 rounded-lg bg-emerald-50 dark:bg-emerald-900/25 text-emerald-500">
                                                            <CheckCircle2 size={28} />
                                                        </div>
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {agingSearch || activeBucket !== 'all'
                                                                ? 'لا توجد نتائج مطابقة للبحث أو الشريحة المحددة'
                                                                : 'ممتاز! لا توجد متأخرات مسجلة ضمن المعايير الحالية'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredAgingStudents.map((row) => (
                                                <tr key={row.student_id} className="hover:bg-slate-50/90 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-4 py-3 font-bold text-slate-900 dark:text-white">
                                                        {row.student_name}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-semibold text-slate-500 dark:text-slate-400">
                                                        {row.grade_name || '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs tabular-nums text-slate-600 dark:text-slate-300">
                                                        {Number(row.bucket_0_30) > 0 ? fmt(row.bucket_0_30, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs tabular-nums text-amber-700 dark:text-amber-400">
                                                        {Number(row.bucket_31_60) > 0 ? fmt(row.bucket_31_60, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs tabular-nums text-orange-700 dark:text-orange-400">
                                                        {Number(row.bucket_61_90) > 0 ? fmt(row.bucket_61_90, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-bold tabular-nums text-rose-600 dark:text-rose-400">
                                                        {Number(row.bucket_over_90) > 0 ? fmt(row.bucket_over_90, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 font-extrabold tabular-nums text-rose-700 dark:text-rose-300 whitespace-nowrap">
                                                        {fmt(row.total_overdue, symbol)}
                                                    </td>
                                                    <td className="px-4 py-3 text-center whitespace-nowrap">
                                                        <SeverityBadge days={row.max_days_overdue} />
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 3: NON-PAYERS REPORT ==================== */}
                {tab === 'non_payers' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2.5">
                                {(can.send_reminders ?? false) && (
                                <button
                                    type="button"
                                    onClick={() => setShowNonPayersRemindModal(true)}
                                    disabled={nonPayersStudents.length === 0}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-amber-600 hover:bg-amber-700 disabled:opacity-50 disabled:cursor-not-allowed text-white text-xs font-bold transition-colors"
                                >
                                    <Bell size={14} />
                                    تذكير جماعي بالسداد ({nonPayersStudents.length})
                                </button>
                                )}
                                <span className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                    الطلاب ذوو الفواتير النشطة بدون أي مبلغ مسدّد
                                </span>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.non-payers.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.non-payers.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">عدد الذين لم يدفعوا نهائياً</p>
                                <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {nonPayersTotals.students_count ?? 0}
                                    <span className="text-xs font-semibold text-slate-400 mr-1.5">طالب</span>
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المبالغ المستحقة</p>
                                <p className="text-xl font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {fmt(nonPayersTotals.total_billed, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المتأخر منها</p>
                                <p className="text-xl font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">
                                    {fmt(nonPayersTotals.total_overdue, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المحجوبون مالياً</p>
                                <p className="text-2xl font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">
                                    {nonPayersTotals.blocked_count ?? 0}
                                    <span className="text-xs font-semibold text-slate-400 mr-1.5">طالب</span>
                                </p>
                            </div>
                        </div>

                        {/* Non-Payers Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <UserX size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        كشف الطلاب الذين لم يدفعوا نهائياً
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredNonPayers.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={nonPayersSearch}
                                        onChange={(e) => setNonPayersSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الرقم، ولي الأمر أو الجوال..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {nonPayersSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setNonPayersSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3 whitespace-nowrap">#</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-4 py-3 whitespace-nowrap">ولي الأمر / الجوال</th>
                                            <th className="px-4 py-3 whitespace-nowrap text-center">الفواتير</th>
                                            <th className="px-4 py-3 whitespace-nowrap">إجمالي المستحق</th>
                                            <th className="px-4 py-3 whitespace-nowrap">المتأخر</th>
                                            <th className="px-4 py-3 whitespace-nowrap">أقرب استحقاق</th>
                                            <th className="px-4 py-3 whitespace-nowrap text-center">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredNonPayers.length === 0 ? (
                                            <tr>
                                                <td colSpan={9} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <CheckCircle2 size={26} className="text-emerald-500" />
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {nonPayersSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'لا يوجد طلاب بدون سداد ضمن المعايير المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredNonPayers.map((row, idx) => (
                                                <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-4 py-3 text-xs text-slate-400 tabular-nums">
                                                        {idx + 1}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="text-xs font-semibold text-slate-700 dark:text-slate-200">{row.parent_name}</div>
                                                        {row.parent_phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums" dir="ltr">
                                                                {row.parent_phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-center text-xs font-bold text-slate-700 dark:text-slate-200 tabular-nums">
                                                        {row.invoices_count}
                                                    </td>
                                                    <td className="px-4 py-3 font-bold text-slate-900 dark:text-white tabular-nums whitespace-nowrap">
                                                        {fmt(row.total_billed, symbol)}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.total_overdue) > 0 ? fmt(row.total_overdue, symbol) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-mono text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                        {row.next_due_date || '—'}
                                                    </td>
                                                    <td className="px-4 py-3 text-center whitespace-nowrap">
                                                        {row.is_result_blocked ? (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60">
                                                                محجوب
                                                            </span>
                                                        ) : Number(row.total_overdue) > 0 ? (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60 tabular-nums">
                                                                متأخر ({row.max_days_overdue} يوم)
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                                                غير متأخر
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 4: STUDENT MOVEMENTS SUMMARY ==================== */}
                {tab === 'movements' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                إجمالي الطلاب: <strong className="text-slate-900 dark:text-white tabular-nums">{movementsTotals.students_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                عدد الحركات في الفترة: <strong className="text-slate-900 dark:text-white tabular-nums">{movementsTotals.entries_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.movements.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.movements.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الرصيد السابق</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {fmt(movementsTotals.opening_balance, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المدين (فواتير / رسوم)</p>
                                <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">
                                    {fmt(movementsTotals.total_debit, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الدائن (سداد / خصوم)</p>
                                <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">
                                    {fmt(movementsTotals.total_credit, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المدفوعات</p>
                                <p className="text-lg font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">
                                    {fmt(movementsTotals.payments_total, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">الرصيد الختامي</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {fmt(movementsTotals.closing_balance, symbol)}
                                </p>
                            </div>
                        </div>

                        {/* Movements Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <ListOrdered size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        ملخص حركة أرصدة الطلاب
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredMovements.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={movementsSearch}
                                        onChange={(e) => setMovementsSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الرقم أو الصف..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {movementsSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setMovementsSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الرصيد السابق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الفواتير</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الاستردادات</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المدفوعات</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الخصومات</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">إجمالي المدين</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">إجمالي الدائن</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الرصيد الختامي</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">الحركات</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredMovements.length === 0 ? (
                                            <tr>
                                                <td colSpan={12} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <FileSpreadsheet size={26} className="text-slate-400" />
                                                        <p className="text-sm font-bold text-slate-600 dark:text-slate-300">
                                                            {movementsSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'لا توجد حركات مالية للطلاب ضمن الفترة المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredMovements.map((row, idx) => (
                                                <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3.5 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3.5 py-2.5">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {Number(row.opening_balance || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums text-slate-700 dark:text-slate-200 whitespace-nowrap">
                                                        {Number(row.invoices_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {Number(row.refunds_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">
                                                        {Number(row.payments_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">
                                                        {Number(row.discounts_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">
                                                        {Number(row.period_debit || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">
                                                        {Number(row.period_credit || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold tabular-nums text-slate-900 dark:text-white whitespace-nowrap">
                                                        {fmt(row.closing_balance, symbol)}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-center text-xs font-bold text-slate-600 dark:text-slate-300 tabular-nums">
                                                        {row.entries_count}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {movementsStudents.length > 0 && !movementsSearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={3} className="px-3.5 py-3">الإجمالي العام</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{Number(movementsTotals.opening_balance || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{Number(movementsTotals.invoices_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{Number(movementsTotals.refunds_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{Number(movementsTotals.payments_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{Number(movementsTotals.discounts_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{Number(movementsTotals.total_debit || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{Number(movementsTotals.total_credit || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(movementsTotals.closing_balance, symbol)}</td>
                                                <td className="px-3.5 py-3 text-center tabular-nums">{movementsTotals.entries_count ?? 0}</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 5: CASHBOX MOVEMENT REPORT ==================== */}
                {tab === 'cashbox' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                سندات مرحّلة: <strong className="text-slate-900 dark:text-white tabular-nums">{cashboxTotals.posted_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                مسودات غير مرحّلة: <strong className="text-amber-700 dark:text-amber-400 tabular-nums">{cashboxTotals.draft_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                دفعات إقفال: <strong className="text-slate-900 dark:text-white tabular-nums">{cashboxTotals.closed_batches_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.cashbox.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.cashbox.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الرصيد الافتتاحي</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {fmt(cashboxTotals.opening_balance, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الوارد (قبض)</p>
                                <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">
                                    {fmt(cashboxTotals.total_inflow, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المنصرف (استرداد)</p>
                                <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">
                                    {fmt(cashboxTotals.total_outflow, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">صافي حركة الفترة</p>
                                <p className="text-lg font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">
                                    {fmt(cashboxTotals.net_movement, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">الرصيد الختامي</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {fmt(cashboxTotals.closing_balance, symbol)}
                                </p>
                            </div>
                        </div>

                        {/* Method Breakdown & Closed Batches */}
                        {(cashboxByMethod.length > 0 || cashboxBatches.length > 0) && (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white mb-3">صافي الصندوق حسب طريقة الدفع</h3>
                                    {cashboxByMethod.length === 0 ? (
                                        <p className="text-xs text-slate-400 py-3 text-center">لا توجد حركات مرحّلة في هذه الفترة</p>
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">
                                                    <tr>
                                                        <th className="px-3 py-2">الطريقة</th>
                                                        <th className="px-3 py-2 text-center">العدد</th>
                                                        <th className="px-3 py-2">وارد</th>
                                                        <th className="px-3 py-2">منصرف</th>
                                                        <th className="px-3 py-2">الصافي</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {cashboxByMethod.map((m) => (
                                                        <tr key={m.method}>
                                                            <td className="px-3 py-2 font-bold text-slate-800 dark:text-slate-100">{getMethodMeta(m.method).label}</td>
                                                            <td className="px-3 py-2 text-center tabular-nums">{m.count}</td>
                                                            <td className="px-3 py-2 text-emerald-700 dark:text-emerald-400 tabular-nums">{Number(m.inflow).toLocaleString('en-US', { minimumFractionDigits: 2 })}</td>
                                                            <td className="px-3 py-2 text-rose-700 dark:text-rose-400 tabular-nums">{Number(m.outflow).toLocaleString('en-US', { minimumFractionDigits: 2 })}</td>
                                                            <td className="px-3 py-2 font-bold text-slate-900 dark:text-white tabular-nums">{fmt(m.net, symbol)}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>

                                <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white mb-3">دفعات إقفال الصندوق اليومية</h3>
                                    {cashboxBatches.length === 0 ? (
                                        <p className="text-xs text-slate-400 py-3 text-center">لا توجد دفعات إقفال صندوق في هذه الفترة</p>
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300">
                                                    <tr>
                                                        <th className="px-3 py-2">رقم الدفعة</th>
                                                        <th className="px-3 py-2">التاريخ</th>
                                                        <th className="px-3 py-2">أمين الصندوق</th>
                                                        <th className="px-3 py-2 text-center">السندات</th>
                                                        <th className="px-3 py-2">الصافي</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {cashboxBatches.map((b) => (
                                                        <tr key={b.id}>
                                                            <td className="px-3 py-2 font-mono font-bold">
                                                                <a
                                                                    href={route('finance.payments.batches.pdf', b.id)}
                                                                    target="_blank"
                                                                    rel="noreferrer"
                                                                    className="text-indigo-600 dark:text-indigo-400 hover:underline"
                                                                >
                                                                    {b.batch_number}
                                                                </a>
                                                            </td>
                                                            <td className="px-3 py-2 font-mono tabular-nums">{b.batch_date}</td>
                                                            <td className="px-3 py-2">{b.cashier_name}</td>
                                                            <td className="px-3 py-2 text-center tabular-nums">{b.payments_count}</td>
                                                            <td className="px-3 py-2 font-bold tabular-nums">{fmt(b.net_total, symbol)}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            </div>
                        )}

                        {/* Cashbox Chronological Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Wallet size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        سجل حركة الصندوق التفصيلي
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredCashboxRows.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={cashboxSearch}
                                        onChange={(e) => setCashboxSearch(e.target.value)}
                                        placeholder="بحث برقم السند، الطالب أو المحصّل..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {cashboxSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setCashboxSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">رقم السند</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">التاريخ</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطريقة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">الحالة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">دفعة الإقفال</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الوارد</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المنصرف</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الرصيد التراكمي</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المحصّل</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        <tr className="bg-slate-50/70 dark:bg-slate-800/40 text-xs font-bold text-slate-700 dark:text-slate-200">
                                            <td colSpan={8} className="px-3.5 py-2.5">الرصيد الافتتاحي قبل الفترة</td>
                                            <td className="px-3.5 py-2.5 tabular-nums whitespace-nowrap">{fmt(cashboxTotals.opening_balance, symbol)}</td>
                                            <td className="px-3.5 py-2.5">—</td>
                                        </tr>
                                        {filteredCashboxRows.length === 0 ? (
                                            <tr>
                                                <td colSpan={10} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <Wallet size={26} className="text-slate-400" />
                                                        <p className="text-sm font-bold text-slate-600 dark:text-slate-300">
                                                            {cashboxSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'لا توجد حركات صندوق في الفترة المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredCashboxRows.map((row) => (
                                                <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <div className="font-mono font-bold text-xs text-slate-900 dark:text-white">{row.receipt_number}</div>
                                                        {row.reference_no && (
                                                            <div className="text-[10px] font-mono text-slate-400">#{row.reference_no}</div>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 font-mono text-xs text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                        {row.payment_date || '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 font-semibold text-slate-800 dark:text-slate-100">
                                                        {row.student_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs whitespace-nowrap">
                                                        {getMethodMeta(row.payment_method).label}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-center whitespace-nowrap">
                                                        {row.status === 'posted' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60">
                                                                مرحّل
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60">
                                                                مسودة
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 font-mono text-xs text-slate-500 dark:text-slate-400 whitespace-nowrap">
                                                        {row.posting_batch_number || '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.inflow) > 0 ? fmt(row.inflow, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.outflow) > 0 ? fmt(row.outflow, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold text-slate-900 dark:text-white tabular-nums whitespace-nowrap">
                                                        {row.running_balance !== null ? fmt(row.running_balance, symbol) : <span className="text-amber-600 dark:text-amber-400">غير مرحّل</span>}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.collector_name}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                        <tr>
                                            <td colSpan={6} className="px-3.5 py-3">الإجمالي العام / الرصيد الختامي (للسندات المرحّلة)</td>
                                            <td className="px-3.5 py-3 text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">{fmt(cashboxTotals.total_inflow, symbol)}</td>
                                            <td className="px-3.5 py-3 text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">{fmt(cashboxTotals.total_outflow, symbol)}</td>
                                            <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(cashboxTotals.closing_balance, symbol)}</td>
                                            <td className="px-3.5 py-3">—</td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 6: BY PAID AMOUNT REPORT ==================== */}
                {tab === 'by_paid' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                سداد كامل: <strong className="text-emerald-700 dark:text-emerald-400 tabular-nums">{byPaidTotals.full_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                سداد جزئي: <strong className="text-amber-700 dark:text-amber-400 tabular-nums">{byPaidTotals.partial_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                لم يدفع: <strong className="text-rose-700 dark:text-rose-400 tabular-nums">{byPaidTotals.none_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.by-paid.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.by-paid.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المستحق</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {fmt(byPaidTotals.total_billed, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المدفوع</p>
                                <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">
                                    {fmt(byPaidTotals.total_paid, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المتبقي</p>
                                <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">
                                    {fmt(byPaidTotals.total_remaining, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">نسبة التحصيل</p>
                                <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">
                                    {Number(byPaidTotals.collection_rate || 0).toFixed(1)}%
                                </p>
                            </div>
                        </div>

                        {/* By-Paid Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <CreditCard size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        كشف الطلاب حسب المبلغ المدفوع
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredByPaid.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={byPaidSearch}
                                        onChange={(e) => setByPaidSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الرقم، ولي الأمر..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {byPaidSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setByPaidSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">ولي الأمر / الجوال</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المستحق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المدفوع</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المتبقي</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">نسبة السداد</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">الحالة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">آخر سداد</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredByPaid.length === 0 ? (
                                            <tr>
                                                <td colSpan={10} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <FileSpreadsheet size={26} className="text-slate-400" />
                                                        <p className="text-sm font-bold text-slate-600 dark:text-slate-300">
                                                            {byPaidSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'لا توجد بيانات مطابقة للفلاتر المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredByPaid.map((row, idx) => (
                                                <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3.5 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3.5 py-2.5">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5">
                                                        <div className="text-xs font-semibold text-slate-700 dark:text-slate-200">{row.parent_name}</div>
                                                        {row.parent_phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums" dir="ltr">
                                                                {row.parent_phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums text-slate-700 dark:text-slate-200 whitespace-nowrap">
                                                        {fmt(row.total_billed, symbol)}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">
                                                        {fmt(row.total_paid, symbol)}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">
                                                        {fmt(row.total_remaining, symbol)}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <div className="flex items-center gap-2">
                                                            <div className="w-16 h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                                <div
                                                                    className="h-full bg-emerald-600 rounded"
                                                                    style={{ width: `${Math.min(100, Number(row.paid_percent || 0))}%` }}
                                                                />
                                                            </div>
                                                            <span className="text-xs font-bold text-slate-700 dark:text-slate-200 tabular-nums">
                                                                {Number(row.paid_percent || 0).toFixed(1)}%
                                                            </span>
                                                        </div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-center whitespace-nowrap">
                                                        {row.payment_status === 'full' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60">
                                                                سداد كامل
                                                            </span>
                                                        ) : row.payment_status === 'partial' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60">
                                                                سداد جزئي
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60">
                                                                لم يدفع
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-mono text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                        {row.last_payment_date || '—'}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {byPaidStudents.length > 0 && !byPaidSearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={4} className="px-3.5 py-3">الإجمالي العام</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(byPaidTotals.total_billed, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(byPaidTotals.total_paid, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(byPaidTotals.total_remaining, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{Number(byPaidTotals.collection_rate || 0).toFixed(1)}%</td>
                                                <td colSpan={2} className="px-3.5 py-3">—</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 7: BY FEE ITEM REPORT ==================== */}
                {tab === 'by_item' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                عدد البنود: <strong className="text-slate-900 dark:text-white tabular-nums">{byItemTotals.fee_types_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                عدد السجلات: <strong className="text-slate-900 dark:text-white tabular-nums">{byItemTotals.items_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                عدد الطلاب: <strong className="text-slate-900 dark:text-white tabular-nums">{byItemTotals.students_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.by-item.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.by-item.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الإجمالي قبل الخصم</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                    {fmt(byItemTotals.gross_total, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الخصومات</p>
                                <p className="text-lg font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">
                                    {fmt(byItemTotals.discount_total, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الضريبة</p>
                                <p className="text-lg font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">
                                    {fmt(byItemTotals.tax_total, symbol)}
                                </p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">الصافي النهائي</p>
                                <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">
                                    {fmt(byItemTotals.net_total, symbol)}
                                </p>
                            </div>
                        </div>

                        {/* Summary by Fee Type */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center gap-2">
                                <Layers size={16} className="text-slate-700 dark:text-slate-300" />
                                <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                    ملخص الرسوم حسب البند
                                </h3>
                            </div>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3 whitespace-nowrap">البند</th>
                                            <th className="px-4 py-3 whitespace-nowrap text-center">الطلاب</th>
                                            <th className="px-4 py-3 whitespace-nowrap text-center">السجلات</th>
                                            <th className="px-4 py-3 whitespace-nowrap">قبل الخصم</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الخصم</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الضريبة</th>
                                            <th className="px-4 py-3 whitespace-nowrap">الصافي</th>
                                            <th className="px-4 py-3 whitespace-nowrap">النسبة من الإجمالي</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {byItemSummary.length === 0 ? (
                                            <tr>
                                                <td colSpan={8} className="text-center py-10 text-xs text-slate-500 dark:text-slate-400">
                                                    لا توجد بنود رسوم مطابقة للمعايير المحددة
                                                </td>
                                            </tr>
                                        ) : (
                                            byItemSummary.map((row, idx) => (
                                                <tr key={`${row.fee_type_code}_${idx}`} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-4 py-2.5 font-bold text-slate-900 dark:text-white">
                                                        {row.fee_type_name}
                                                        <span className="mr-2 text-[10px] font-mono text-slate-400">{row.fee_type_code}</span>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-center text-xs font-bold tabular-nums">{row.students_count}</td>
                                                    <td className="px-4 py-2.5 text-center text-xs tabular-nums">{row.items_count}</td>
                                                    <td className="px-4 py-2.5 text-xs tabular-nums whitespace-nowrap">{fmt(row.gross_total, symbol)}</td>
                                                    <td className="px-4 py-2.5 text-xs tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{fmt(row.discount_total, symbol)}</td>
                                                    <td className="px-4 py-2.5 text-xs tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">{fmt(row.tax_total, symbol)}</td>
                                                    <td className="px-4 py-2.5 text-xs font-bold tabular-nums text-slate-900 dark:text-white whitespace-nowrap">{fmt(row.net_total, symbol)}</td>
                                                    <td className="px-4 py-2.5 whitespace-nowrap">
                                                        <div className="flex items-center gap-2">
                                                            <div className="w-20 h-1.5 rounded bg-slate-100 dark:bg-slate-800 overflow-hidden">
                                                                <div className="h-full bg-slate-700 dark:bg-slate-300 rounded" style={{ width: `${Math.min(100, Number(row.share_percent || 0))}%` }} />
                                                            </div>
                                                            <span className="text-xs font-bold tabular-nums">{Number(row.share_percent || 0).toFixed(1)}%</span>
                                                        </div>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {/* Detailed Items Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <FileText size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        تفاصيل البنود على مستوى الطلاب
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredByItemDetails.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={byItemSearch}
                                        onChange={(e) => setByItemSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الفاتورة أو البند..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {byItemSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setByItemSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">البند</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">رقم الفاتورة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">الكمية</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">قبل الخصم</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الخصم</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الضريبة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الصافي</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredByItemDetails.length === 0 ? (
                                            <tr>
                                                <td colSpan={10} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <FileSpreadsheet size={26} className="text-slate-400" />
                                                        <p className="text-sm font-bold text-slate-600 dark:text-slate-300">
                                                            {byItemSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'لا توجد تفاصيل بنود ضمن المعايير المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredByItemDetails.map((row, idx) => (
                                                <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3.5 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold text-slate-800 dark:text-slate-100 whitespace-nowrap">
                                                        {row.fee_type_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 font-mono text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.invoice_number}
                                                    </td>
                                                    <td className="px-3.5 py-2.5">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-center text-xs tabular-nums">{row.quantity}</td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums whitespace-nowrap">{fmt(row.gross_amount, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{fmt(row.discount_amount, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">{fmt(row.tax_amount, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold tabular-nums text-slate-900 dark:text-white whitespace-nowrap">{fmt(row.line_total, symbol)}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {byItemDetails.length > 0 && !byItemSearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={6} className="px-3.5 py-3">الإجمالي العام</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(byItemTotals.gross_total, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{fmt(byItemTotals.discount_total, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">{fmt(byItemTotals.tax_total, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(byItemTotals.net_total, symbol)}</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 8: DETAILED TUITION FEES REPORT ==================== */}
                {tab === 'tuition_details' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                عدد الفواتير: <strong className="text-slate-900 dark:text-white tabular-nums">{tuitionTotals.invoices_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                عدد الطلاب: <strong className="text-slate-900 dark:text-white tabular-nums">{tuitionTotals.students_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                بنود الرسوم: <strong className="text-slate-900 dark:text-white tabular-nums">{tuitionFeeColumns.length}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.tuition-details.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.tuition-details.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الإجمالي قبل الخصم</p>
                                <p className="text-base font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmt(tuitionTotals.subtotal, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الخصومات</p>
                                <p className="text-base font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">{fmt(tuitionTotals.discount_total, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الضريبة</p>
                                <p className="text-base font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">{fmt(tuitionTotals.tax_total, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">الصافي النهائي</p>
                                <p className="text-base font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmt(tuitionTotals.net_total, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المدفوع</p>
                                <p className="text-base font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">{fmt(tuitionTotals.paid_total, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المتبقي</p>
                                <p className="text-base font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">{fmt(tuitionTotals.remaining_balance, symbol)}</p>
                            </div>
                        </div>

                        {/* Detailed Matrix Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <FileSpreadsheet size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        الكشف التفصيلي للرسوم الدراسية (حسب البنود والفواتير)
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredTuitionRows.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={tuitionSearch}
                                        onChange={(e) => setTuitionSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الفاتورة، ولي الأمر..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {tuitionSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setTuitionSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3 py-3 whitespace-nowrap">رقم الفاتورة</th>
                                            <th className="px-3 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-3 py-3 whitespace-nowrap">خطة التقسيط</th>
                                            {tuitionFeeColumns.map((col) => (
                                                <th key={col.key} className="px-3 py-3 whitespace-nowrap bg-slate-100/70 dark:bg-slate-800">
                                                    {col.name}
                                                </th>
                                            ))}
                                            <th className="px-3 py-3 whitespace-nowrap">قبل الخصم</th>
                                            <th className="px-3 py-3 whitespace-nowrap">الخصم</th>
                                            <th className="px-3 py-3 whitespace-nowrap">الضريبة</th>
                                            <th className="px-3 py-3 whitespace-nowrap">الصافي</th>
                                            <th className="px-3 py-3 whitespace-nowrap">المدفوع</th>
                                            <th className="px-3 py-3 whitespace-nowrap">المتبقي</th>
                                            <th className="px-3 py-3 whitespace-nowrap text-center">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredTuitionRows.length === 0 ? (
                                            <tr>
                                                <td colSpan={12 + tuitionFeeColumns.length} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <FileSpreadsheet size={26} className="text-slate-400" />
                                                        <p className="text-sm font-bold text-slate-600 dark:text-slate-300">
                                                            {tuitionSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'لا توجد فواتير مطابقة للمعايير المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredTuitionRows.map((row, idx) => (
                                                <tr key={row.invoice_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                                        <a
                                                            href={route('finance.invoices.pdf', row.invoice_id)}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="font-mono font-bold text-xs text-indigo-600 dark:text-indigo-400 hover:underline"
                                                        >
                                                            {row.invoice_number}
                                                        </a>
                                                        <div className="text-[10px] font-mono text-slate-400 tabular-nums">{row.issue_date}</div>
                                                    </td>
                                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-3 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.installment_plan_name}
                                                    </td>
                                                    {tuitionFeeColumns.map((col) => {
                                                        const val = Number(row.fee_breakdown?.[col.key] || 0);
                                                        return (
                                                            <td key={col.key} className="px-3 py-2.5 text-xs tabular-nums text-slate-700 dark:text-slate-200 whitespace-nowrap bg-slate-50/40 dark:bg-slate-800/20">
                                                                {val > 0 ? val.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'}
                                                            </td>
                                                        );
                                                    })}
                                                    <td className="px-3 py-2.5 text-xs tabular-nums whitespace-nowrap">{Number(row.subtotal || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                    <td className="px-3 py-2.5 text-xs tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">
                                                        {Number(row.discount_total) > 0 ? Number(row.discount_total).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-xs tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">
                                                        {Number(row.tax_total) > 0 ? Number(row.tax_total).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-xs font-bold tabular-nums text-slate-900 dark:text-white whitespace-nowrap">{fmt(row.net_total, symbol)}</td>
                                                    <td className="px-3 py-2.5 text-xs font-bold tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(row.paid_total, symbol)}</td>
                                                    <td className="px-3 py-2.5 text-xs font-bold tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(row.remaining_balance, symbol)}</td>
                                                    <td className="px-3 py-2.5 text-center whitespace-nowrap">
                                                        {row.status === 'paid' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60">مدفوعة</span>
                                                        ) : row.status === 'partial' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60">جزئية</span>
                                                        ) : row.status === 'overdue' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60">متأخرة</span>
                                                        ) : (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">صادرة</span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {tuitionRows.length > 0 && !tuitionSearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={5} className="px-3 py-3">الإجمالي العام</td>
                                                {tuitionFeeColumns.map((col) => (
                                                    <td key={col.key} className="px-3 py-3 tabular-nums whitespace-nowrap">
                                                        {Number(tuitionTotals.fee_totals?.[col.key] || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                ))}
                                                <td className="px-3 py-3 tabular-nums whitespace-nowrap">{Number(tuitionTotals.subtotal || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3 py-3 tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{Number(tuitionTotals.discount_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3 py-3 tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">{Number(tuitionTotals.tax_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</td>
                                                <td className="px-3 py-3 tabular-nums whitespace-nowrap">{fmt(tuitionTotals.net_total, symbol)}</td>
                                                <td className="px-3 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(tuitionTotals.paid_total, symbol)}</td>
                                                <td className="px-3 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(tuitionTotals.remaining_balance, symbol)}</td>
                                                <td className="px-3 py-3">—</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 9: REMAINING FEES REPORT ==================== */}
                {tab === 'remaining' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                عدد الطلاب ذوي المتبقي: <strong className="text-slate-900 dark:text-white tabular-nums">{remainingTotals.students_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                المحجوبون مالياً: <strong className="text-rose-700 dark:text-rose-400 tabular-nums">{remainingTotals.blocked_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.remaining.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.remaining.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المستحق</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmt(remainingTotals.total_billed, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المدفوع</p>
                                <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">{fmt(remainingTotals.total_paid, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">إجمالي المتبقي</p>
                                <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">{fmt(remainingTotals.total_remaining, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المتأخر منها</p>
                                <p className="text-lg font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">{fmt(remainingTotals.total_overdue, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">غير مستحق بعد</p>
                                <p className="text-lg font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">{fmt(remainingTotals.upcoming_amount, symbol)}</p>
                            </div>
                        </div>

                        {/* Remaining Fees Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Clock size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        كشف المتبقي من الرسوم الدراسية
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredRemaining.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={remainingSearch}
                                        onChange={(e) => setRemainingSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الرقم، ولي الأمر..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {remainingSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setRemainingSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">ولي الأمر / الجوال</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المستحق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المدفوع</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المتبقي</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المتأخر</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">غير مستحق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">أقرب استحقاق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredRemaining.length === 0 ? (
                                            <tr>
                                                <td colSpan={11} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <CheckCircle2 size={26} className="text-emerald-500" />
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {remainingSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'ممتاز! لا توجد مبالغ متبقية ضمن المعايير المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredRemaining.map((row, idx) => (
                                                <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3.5 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5">
                                                        <div className="text-xs font-semibold text-slate-700 dark:text-slate-200">{row.parent_name}</div>
                                                        {row.parent_phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums" dir="ltr">
                                                                {row.parent_phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums whitespace-nowrap">{fmt(row.total_billed, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">{fmt(row.total_paid, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <div className="text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums">{fmt(row.total_remaining, symbol)}</div>
                                                        <div className="text-[10px] text-slate-400 tabular-nums">{Number(row.remaining_percent || 0).toFixed(1)}% متبقٍ ({row.unpaid_installments_count} قسط)</div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold text-amber-700 dark:text-amber-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.overdue_amount) > 0 ? fmt(row.overdue_amount, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs text-sky-700 dark:text-sky-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.upcoming_amount) > 0 ? fmt(row.upcoming_amount, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-mono text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                        {row.next_due_date || '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-center whitespace-nowrap">
                                                        {row.is_result_blocked ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60">
                                                                محجوب
                                                            </span>
                                                        ) : Number(row.overdue_amount) > 0 ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60 tabular-nums">
                                                                متأخر ({row.max_days_overdue} يوم)
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                                                غير متأخر
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {remainingStudents.length > 0 && !remainingSearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={4} className="px-3.5 py-3">الإجمالي العام</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(remainingTotals.total_billed, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(remainingTotals.total_paid, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(remainingTotals.total_remaining, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">{fmt(remainingTotals.total_overdue, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{fmt(remainingTotals.upcoming_amount, symbol)}</td>
                                                <td colSpan={2} className="px-3.5 py-3">—</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 10: REMAINING INSTALLMENTS REPORT ==================== */}
                {tab === 'remaining_installments' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                عدد الأقساط المفتوحة: <strong className="text-slate-900 dark:text-white tabular-nums">{remInstTotals.installments_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                عدد الطلاب: <strong className="text-slate-900 dark:text-white tabular-nums">{remInstTotals.students_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                أقساط متأخرة: <strong className="text-rose-700 dark:text-rose-400 tabular-nums">{remInstTotals.overdue_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.remaining-installments.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.remaining-installments.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الأقساط المفتوحة</p>
                                <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{remInstTotals.installments_count ?? 0}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي قيمة الأقساط</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmt(remInstTotals.total_amount, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المدفوع منها</p>
                                <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">{fmt(remInstTotals.total_paid, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">إجمالي المتبقي</p>
                                <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">{fmt(remInstTotals.total_remaining, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المتأخر منها</p>
                                <p className="text-lg font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">{fmt(remInstTotals.total_overdue, symbol)}</p>
                            </div>
                        </div>

                        {/* Installments Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Calendar size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        كشف المتبقي من الرسوم (تفصيلي أقساط)
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredRemInst.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={remInstSearch}
                                        onChange={(e) => setRemInstSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الفاتورة، القسط..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {remInstSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setRemInstSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الفاتورة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">ولي الأمر / الجوال</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">القسط</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">تاريخ الاستحقاق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">قيمة القسط</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المدفوع</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المتبقي</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredRemInst.length === 0 ? (
                                            <tr>
                                                <td colSpan={11} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <CheckCircle2 size={26} className="text-emerald-500" />
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {remInstSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'لا توجد أقساط متبقية ضمن المعايير المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredRemInst.map((row, idx) => (
                                                <tr key={row.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3.5 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <a
                                                            href={route('finance.invoices.pdf', row.invoice_id)}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                            className="font-mono font-bold text-xs text-indigo-600 dark:text-indigo-400 hover:underline"
                                                        >
                                                            {row.invoice_number}
                                                        </a>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5">
                                                        <div className="text-xs font-semibold text-slate-700 dark:text-slate-200">{row.parent_name}</div>
                                                        {row.parent_phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums" dir="ltr">
                                                                {row.parent_phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold text-slate-800 dark:text-slate-100 whitespace-nowrap">
                                                        {row.title}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-mono text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                        {row.due_date || '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs tabular-nums whitespace-nowrap">{fmt(row.amount, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">{fmt(row.paid_amount, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">{fmt(row.remaining_amount, symbol)}</td>
                                                    <td className="px-3.5 py-2.5 text-center whitespace-nowrap">
                                                        {row.is_overdue ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60 tabular-nums">
                                                                متأخر ({row.days_overdue} يوم)
                                                            </span>
                                                        ) : row.status === 'partial' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60">
                                                                جزئي
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                                                قادم
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {remInstRows.length > 0 && !remInstSearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={7} className="px-3.5 py-3">الإجمالي العام</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(remInstTotals.total_amount, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(remInstTotals.total_paid, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(remInstTotals.total_remaining, symbol)}</td>
                                                <td className="px-3.5 py-3">—</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 11: REMAINING BY PARENT REPORT ==================== */}
                {tab === 'remaining_parent' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                عدد أولياء الأمور: <strong className="text-slate-900 dark:text-white tabular-nums">{remParentTotals.parents_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                عدد الأبناء: <strong className="text-slate-900 dark:text-white tabular-nums">{remParentTotals.children_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                أبناء محجوبون: <strong className="text-rose-700 dark:text-rose-400 tabular-nums">{remParentTotals.blocked_children_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.remaining-by-parent.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.remaining-by-parent.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المستحق</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmt(remParentTotals.total_billed, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المدفوع</p>
                                <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">{fmt(remParentTotals.total_paid, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">إجمالي المتبقي</p>
                                <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">{fmt(remParentTotals.total_remaining, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المتأخر منها</p>
                                <p className="text-lg font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">{fmt(remParentTotals.total_overdue, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">غير مستحق بعد</p>
                                <p className="text-lg font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">{fmt(remParentTotals.upcoming_amount, symbol)}</p>
                            </div>
                        </div>

                        {/* Parents Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Users size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        كشف المتبقي من الرسوم حسب ولي الأمر
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredRemParents.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={remParentSearch}
                                        onChange={(e) => setRemParentSearch(e.target.value)}
                                        placeholder="بحث باسم ولي الأمر، الجوال أو الابن..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {remParentSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setRemParentSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">ولي الأمر / الجوال</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الأبناء</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المستحق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المدفوع</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المتبقي</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">المتأخر</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">غير مستحق</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">أقرب استحقاق</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredRemParents.length === 0 ? (
                                            <tr>
                                                <td colSpan={9} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <CheckCircle2 size={26} className="text-emerald-500" />
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {remParentSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'ممتاز! لا توجد مبالغ متبقية على أولياء الأمور ضمن المعايير المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredRemParents.map((row, idx) => (
                                                <tr key={row.group_key} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors align-top">
                                                    <td className="px-3.5 py-3 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        <div className="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                                                            <span>{row.parent_name}</span>
                                                            {row.is_unlinked && (
                                                                <span className="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60 text-[10px] font-bold">
                                                                    غير مرتبط
                                                                </span>
                                                            )}
                                                        </div>
                                                        {row.parent_phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums mt-0.5" dir="ltr">
                                                                {row.parent_phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-3">
                                                        <div className="flex flex-col gap-1">
                                                            {(row.children || []).map((c) => (
                                                                <div key={c.student_id} className="flex flex-wrap items-center gap-1.5 text-xs">
                                                                    <Link
                                                                        href={route('finance.students.show', c.student_id)}
                                                                        className="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                                                                    >
                                                                        {c.student_name}
                                                                    </Link>
                                                                    <span className="text-[11px] text-slate-400">({c.grade_name})</span>
                                                                    <span className="text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                                                        {fmt(c.remaining, symbol)}
                                                                    </span>
                                                                    {c.is_result_blocked && (
                                                                        <span className="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60 text-[10px] font-bold">
                                                                            محجوب
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </td>
                                                    <td className="px-3.5 py-3 text-xs tabular-nums whitespace-nowrap">{fmt(row.total_billed, symbol)}</td>
                                                    <td className="px-3.5 py-3 text-xs font-semibold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">{fmt(row.total_paid, symbol)}</td>
                                                    <td className="px-3.5 py-3 whitespace-nowrap">
                                                        <div className="text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums">{fmt(row.total_remaining, symbol)}</div>
                                                        <div className="text-[10px] text-slate-400 tabular-nums">{Number(row.remaining_percent || 0).toFixed(1)}% متبقٍ ({row.unpaid_installments_count} قسط)</div>
                                                    </td>
                                                    <td className="px-3.5 py-3 text-xs font-bold text-amber-700 dark:text-amber-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.overdue_amount) > 0 ? fmt(row.overdue_amount, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3.5 py-3 text-xs text-sky-700 dark:text-sky-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.upcoming_amount) > 0 ? fmt(row.upcoming_amount, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3.5 py-3 text-xs font-mono text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                        {row.next_due_date || '—'}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {remParents.length > 0 && !remParentSearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={3} className="px-3.5 py-3">الإجمالي العام</td>
                                                <td className="px-3.5 py-3 tabular-nums whitespace-nowrap">{fmt(remParentTotals.total_billed, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(remParentTotals.total_paid, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(remParentTotals.total_remaining, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">{fmt(remParentTotals.total_overdue, symbol)}</td>
                                                <td className="px-3.5 py-3 tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{fmt(remParentTotals.upcoming_amount, symbol)}</td>
                                                <td className="px-3.5 py-3">—</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 12: REMAINING BY PARENT INSTALLMENTS MATRIX ==================== */}
                {tab === 'remaining_parent_installments' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                أولياء الأمور: <strong className="text-slate-900 dark:text-white tabular-nums">{remPITotals.parents_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                الأبناء: <strong className="text-slate-900 dark:text-white tabular-nums">{remPITotals.children_count ?? 0}</strong>
                                <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                الأقساط المفتوحة: <strong className="text-slate-900 dark:text-white tabular-nums">{remPITotals.installments_count ?? 0}</strong>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.remaining-parent-installments.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.remaining-parent-installments.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">إجمالي المتبقي</p>
                                <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">{fmt(remPITotals.total_remaining, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">المتأخر منها</p>
                                <p className="text-lg font-bold text-amber-700 dark:text-amber-400 mt-1.5 tabular-nums">{fmt(remPITotals.total_overdue, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">غير مستحق بعد</p>
                                <p className="text-lg font-bold text-sky-700 dark:text-sky-400 mt-1.5 tabular-nums">{fmt(remPITotals.upcoming_amount, symbol)}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">عدد الأقساط المفتوحة</p>
                                <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{remPITotals.installments_count ?? 0}</p>
                            </div>
                        </div>

                        {/* Matrix Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <Calendar size={16} className="text-slate-700 dark:text-slate-300" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        كشف المتبقي حسب ولي الأمر (موزّع على الأقساط)
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredRemPI.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={remPISearch}
                                        onChange={(e) => setRemPISearch(e.target.value)}
                                        placeholder="بحث باسم ولي الأمر، الجوال أو الابن..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {remPISearch && (
                                        <button
                                            type="button"
                                            onClick={() => setRemPISearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3 py-3 whitespace-nowrap">ولي الأمر / الجوال</th>
                                            <th className="px-3 py-3 whitespace-nowrap">الأبناء</th>
                                            {remPICols.map((col) => (
                                                <th key={col.key} className="px-3 py-3 whitespace-nowrap bg-slate-100/70 dark:bg-slate-800">
                                                    {col.label}
                                                </th>
                                            ))}
                                            <th className="px-3 py-3 whitespace-nowrap">إجمالي المتبقي</th>
                                            <th className="px-3 py-3 whitespace-nowrap">المتأخر</th>
                                            <th className="px-3 py-3 whitespace-nowrap">غير مستحق</th>
                                            <th className="px-3 py-3 whitespace-nowrap">أقرب استحقاق</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredRemPI.length === 0 ? (
                                            <tr>
                                                <td colSpan={7 + remPICols.length} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <CheckCircle2 size={26} className="text-emerald-500" />
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {remPISearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'ممتاز! لا توجد أقساط متبقية ضمن المعايير المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredRemPI.map((row, idx) => (
                                                <tr key={row.group_key} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors align-top">
                                                    <td className="px-3 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3 py-2.5 whitespace-nowrap">
                                                        <div className="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                                                            <span>{row.parent_name}</span>
                                                            {row.is_unlinked && (
                                                                <span className="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60 text-[10px] font-bold">
                                                                    غير مرتبط
                                                                </span>
                                                            )}
                                                        </div>
                                                        {row.parent_phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums mt-0.5" dir="ltr">
                                                                {row.parent_phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        <div className="flex flex-col gap-0.5">
                                                            {(row.children || []).map((c) => (
                                                                <div key={c.student_id} className="text-xs whitespace-nowrap">
                                                                    <Link
                                                                        href={route('finance.students.show', c.student_id)}
                                                                        className="font-semibold text-indigo-600 dark:text-indigo-400 hover:underline"
                                                                    >
                                                                        {c.student_name}
                                                                    </Link>
                                                                    <span className="text-[10px] text-slate-400 mr-1">({c.grade_name})</span>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </td>
                                                    {remPICols.map((col) => {
                                                        const val = Number(row.installment_breakdown?.[col.key] || 0);
                                                        return (
                                                            <td key={col.key} className="px-3 py-2.5 text-xs tabular-nums text-slate-700 dark:text-slate-200 whitespace-nowrap bg-slate-50/40 dark:bg-slate-800/20">
                                                                {val > 0 ? val.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'}
                                                            </td>
                                                        );
                                                    })}
                                                    <td className="px-3 py-2.5 text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">
                                                        {fmt(row.total_remaining, symbol)}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-xs font-bold text-amber-700 dark:text-amber-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.overdue_amount) > 0 ? fmt(row.overdue_amount, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-xs text-sky-700 dark:text-sky-400 tabular-nums whitespace-nowrap">
                                                        {Number(row.upcoming_amount) > 0 ? fmt(row.upcoming_amount, symbol) : '—'}
                                                    </td>
                                                    <td className="px-3 py-2.5 text-xs font-mono text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                        {row.next_due_date || '—'}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                    {remPIParents.length > 0 && !remPISearch && (
                                        <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                            <tr>
                                                <td colSpan={3} className="px-3 py-3">الإجمالي العام</td>
                                                {remPICols.map((col) => (
                                                    <td key={col.key} className="px-3 py-3 tabular-nums whitespace-nowrap">
                                                        {Number(remPITotals.installment_totals?.[col.key] || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                                                    </td>
                                                ))}
                                                <td className="px-3 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(remPITotals.total_remaining, symbol)}</td>
                                                <td className="px-3 py-3 tabular-nums text-amber-700 dark:text-amber-400 whitespace-nowrap">{fmt(remPITotals.total_overdue, symbol)}</td>
                                                <td className="px-3 py-3 tabular-nums text-sky-700 dark:text-sky-400 whitespace-nowrap">{fmt(remPITotals.upcoming_amount, symbol)}</td>
                                                <td className="px-3 py-3">—</td>
                                            </tr>
                                        </tfoot>
                                    )}
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== TAB 13: STUDENTS WITHOUT FEE ITEMS ==================== */}
                {tab === 'missing_fees' && (
                    <div className="space-y-4">
                        {/* Action Bar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2.5">
                                <Link
                                    href={route('finance.billing.index')}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-colors"
                                >
                                    <Layers size={14} />
                                    إنزال الرسوم لهم
                                </Link>
                                <span className="text-xs font-semibold text-slate-500 dark:text-slate-400">
                                    البند المفحوص: <strong className="text-slate-900 dark:text-white">{missingTotals.target_fee_type_name || 'أي بند رسوم'}</strong>
                                </span>
                            </div>

                            <div className="flex flex-wrap gap-2">
                                <a
                                    href={`${route('finance.reports.missing-fees.csv')}?${queryStr}`}
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                >
                                    <Download size={14} />
                                    تصدير CSV
                                </a>
                                <a
                                    href={`${route('finance.reports.missing-fees.pdf')}?${queryStr}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                >
                                    <Printer size={14} />
                                    طباعة PDF
                                </a>
                            </div>
                        </div>

                        {/* KPI Summary Cards */}
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الطلاب المقيدين</p>
                                <p className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{missingTotals.total_enrolled ?? 0}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                <p className="text-xs font-bold text-slate-600 dark:text-slate-300">بدون البند / الرسوم</p>
                                <p className="text-2xl font-bold text-amber-700 dark:text-amber-400 mt-1 tabular-nums">{missingTotals.students_count ?? 0}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">بدون أي فاتورة</p>
                                <p className="text-2xl font-bold text-rose-700 dark:text-rose-400 mt-1 tabular-nums">{missingTotals.no_invoice_count ?? 0}</p>
                            </div>
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                <p className="text-xs font-bold text-slate-500 dark:text-slate-400">لديهم فاتورة بدون البند</p>
                                <p className="text-2xl font-bold text-sky-700 dark:text-sky-400 mt-1 tabular-nums">{missingTotals.missing_item_count ?? 0}</p>
                            </div>
                        </div>

                        {/* Table */}
                        <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                            <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="flex items-center gap-2">
                                    <AlertCircle size={16} className="text-amber-600 dark:text-amber-400" />
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        طلاب بدون بنود الرسوم الدراسية
                                    </h3>
                                    <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                        {filteredMissingRows.length}
                                    </span>
                                </div>
                                <div className="relative w-full sm:w-72">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        value={missingSearch}
                                        onChange={(e) => setMissingSearch(e.target.value)}
                                        placeholder="بحث باسم الطالب، الرقم، ولي الأمر..."
                                        className="w-full pr-8 pl-7 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-xs focus:bg-white dark:focus:bg-slate-900 focus:border-slate-500 transition-colors"
                                    />
                                    {missingSearch && (
                                        <button
                                            type="button"
                                            onClick={() => setMissingSearch('')}
                                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600"
                                        >
                                            <X size={13} />
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-3.5 py-3 whitespace-nowrap">#</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الطالب</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">ولي الأمر / الجوال</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">النقل</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap">رقم الفاتورة</th>
                                            <th className="px-3.5 py-3 whitespace-nowrap text-center">الحالة</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                        {filteredMissingRows.length === 0 ? (
                                            <tr>
                                                <td colSpan={7} className="text-center py-12 px-4">
                                                    <div className="flex flex-col items-center gap-2">
                                                        <CheckCircle2 size={26} className="text-emerald-500" />
                                                        <p className="text-sm font-bold text-slate-700 dark:text-slate-200">
                                                            {missingSearch
                                                                ? 'لا توجد نتائج مطابقة للبحث'
                                                                : 'ممتاز! جميع الطلاب المقيدين لديهم بنود الرسوم المحددة'}
                                                        </p>
                                                    </div>
                                                </td>
                                            </tr>
                                        ) : (
                                            filteredMissingRows.map((row, idx) => (
                                                <tr key={row.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-3.5 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                    <td className="px-3.5 py-2.5 whitespace-nowrap">
                                                        <Link
                                                            href={route('finance.students.show', row.student_id)}
                                                            className="font-bold text-slate-900 dark:text-white hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                                        >
                                                            {row.student_name}
                                                        </Link>
                                                        <div className="text-[11px] font-mono text-slate-400 tabular-nums">{row.username}</div>
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.grade_name} / {row.division_name}
                                                    </td>
                                                    <td className="px-3.5 py-2.5">
                                                        <div className="text-xs font-semibold text-slate-700 dark:text-slate-200">{row.parent_name}</div>
                                                        {row.parent_phone && (
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums" dir="ltr">
                                                                {row.parent_phone}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-center text-xs whitespace-nowrap">
                                                        {row.transport_subscription ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800/60">مشترك</span>
                                                        ) : (
                                                            <span className="text-slate-400">—</span>
                                                        )}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 font-mono text-xs text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                        {row.invoice_number || '—'}
                                                    </td>
                                                    <td className="px-3.5 py-2.5 text-center whitespace-nowrap">
                                                        {row.missing_reason === 'no_invoice' ? (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60">
                                                                بدون أي فاتورة
                                                            </span>
                                                        ) : (
                                                            <span className="inline-flex px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60">
                                                                فاتورة بدون البند
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* ==================== PRIMARY TAB: ACCOUNT STATEMENTS ==================== */}
                {tab === 'account_statements' && (
                    <div className="space-y-4">
                        {!selectedStatementStudent || !accountStatement ? (
                            <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-10 text-center">
                                <div className="inline-flex p-3 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-500 mb-3">
                                    <FileText size={26} />
                                </div>
                                <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                    اختر طالباً لعرض كشف الحساب التفصيلي
                                </h3>
                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                    استخدم حقل البحث أو قائمة اختيار الطالب بالأعلى لعرض الحركات (مدين / دائن / رصيد تراكمي) وطباعة كشف الحساب PDF.
                                </p>
                            </div>
                        ) : (
                            <>
                                {/* Student Header & Actions */}
                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                                {selectedStatementStudent.name}
                                            </h3>
                                            <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-mono text-slate-600 dark:text-slate-300">
                                                {selectedStatementStudent.username}
                                            </span>
                                            {selectedStatementStudent.is_result_blocked && (
                                                <span className="px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60 text-[11px] font-bold">
                                                    محجوب مالياً
                                                </span>
                                            )}
                                        </div>
                                        <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                            {selectedStatementStudent.grade_name} / {selectedStatementStudent.division_name}
                                            <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                            ولي الأمر: {selectedStatementStudent.parent_name}
                                            {selectedStatementStudent.parent_phone ? ` (${selectedStatementStudent.parent_phone})` : ''}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2 shrink-0">
                                        <Link
                                            href={route('finance.students.show', selectedStatementStudent.id)}
                                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                        >
                                            <User size={14} />
                                            الملف المالي
                                        </Link>
                                        <a
                                            href={statementPdfUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                        >
                                            <Printer size={14} />
                                            طباعة كشف الحساب PDF
                                        </a>
                                    </div>
                                </div>

                                {/* KPI Summary Cards */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الرصيد الافتتاحي</p>
                                        <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                            {fmt(accountStatement.opening_balance, symbol)}
                                        </p>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المدين</p>
                                        <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">
                                            {fmt(accountStatement.total_debit, symbol)}
                                        </p>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الدائن</p>
                                        <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">
                                            {fmt(accountStatement.total_credit, symbol)}
                                        </p>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                        <p className="text-xs font-bold text-slate-600 dark:text-slate-300">الرصيد الختامي</p>
                                        <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                            {fmt(accountStatement.closing_balance, symbol)}
                                        </p>
                                    </div>
                                </div>

                                {/* Ledger Entries Table */}
                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <FileText size={16} className="text-slate-700 dark:text-slate-300" />
                                            <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                                حركات كشف الحساب
                                            </h3>
                                            <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                                {(accountStatement.entries || []).length}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm text-right">
                                            <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                                <tr>
                                                    <th className="px-4 py-3 whitespace-nowrap">#</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">التاريخ</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">نوع الحركة</th>
                                                    <th className="px-4 py-3">البيان</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">مدين</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">دائن</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">الرصيد التراكمي</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                                <tr className="bg-slate-50/70 dark:bg-slate-800/40 text-xs font-bold text-slate-700 dark:text-slate-200">
                                                    <td colSpan={6} className="px-4 py-2.5">الرصيد الافتتاحي قبل الفترة</td>
                                                    <td className="px-4 py-2.5 tabular-nums whitespace-nowrap">{fmt(accountStatement.opening_balance, symbol)}</td>
                                                </tr>
                                                {(accountStatement.entries || []).length === 0 ? (
                                                    <tr>
                                                        <td colSpan={7} className="text-center py-10 text-xs text-slate-500 dark:text-slate-400">
                                                            لا توجد حركات مالية لهذا الطالب ضمن الفترة المحددة
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    (accountStatement.entries || []).map((entry, idx) => {
                                                        const meta = STATEMENT_ENTRY_LABELS[entry.entry_type] || {
                                                            label: entry.entry_type || 'حركة',
                                                            cls: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                                                        };
                                                        return (
                                                            <tr key={entry.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                                <td className="px-4 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                                <td className="px-4 py-2.5 font-mono text-xs text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                                    {entry.entry_date || '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 whitespace-nowrap">
                                                                    <span className={`inline-flex px-2 py-0.5 rounded text-[11px] font-bold border ${meta.cls}`}>
                                                                        {meta.label}
                                                                    </span>
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs text-slate-700 dark:text-slate-200">
                                                                    {entry.description || '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">
                                                                    {Number(entry.debit) > 0 ? fmt(entry.debit, symbol) : '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs font-bold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">
                                                                    {Number(entry.credit) > 0 ? fmt(entry.credit, symbol) : '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs font-bold text-slate-900 dark:text-white tabular-nums whitespace-nowrap">
                                                                    {fmt(entry.running_balance, symbol)}
                                                                </td>
                                                            </tr>
                                                        );
                                                    })
                                                )}
                                            </tbody>
                                            <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                                <tr>
                                                    <td colSpan={4} className="px-4 py-3">الإجمالي العام / الرصيد الختامي</td>
                                                    <td className="px-4 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(accountStatement.total_debit, symbol)}</td>
                                                    <td className="px-4 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(accountStatement.total_credit, symbol)}</td>
                                                    <td className="px-4 py-3 tabular-nums whitespace-nowrap">{fmt(accountStatement.closing_balance, symbol)}</td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>

                                {studentFeeItemStatement?.items?.length > 0 && (
                                    <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                        <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs text-slate-800 dark:text-slate-100">
                                            ملخص حساب الطالب حسب بنود الرسوم
                                        </div>
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-xs text-right">
                                                <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                                    <tr>
                                                        <th className="px-4 py-2.5">بند الرسوم</th>
                                                        <th className="px-4 py-2.5">المفوتر</th>
                                                        <th className="px-4 py-2.5">المسدّد (نسبي)</th>
                                                        <th className="px-4 py-2.5">المتبقي</th>
                                                        <th className="px-4 py-2.5 w-44">نسبة السداد</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                    {studentFeeItemStatement.items.map((item) => (
                                                        <tr key={item.fee_type_name} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                            <td className="px-4 py-2.5 font-bold text-slate-900 dark:text-white">{item.fee_type_name}</td>
                                                            <td className="px-4 py-2.5 tabular-nums font-semibold">{fmt(item.billed_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5 tabular-nums font-bold text-emerald-700">{fmt(item.paid_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5 tabular-nums font-bold text-rose-600">{fmt(item.remaining_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5">
                                                                <div className="flex items-center gap-2">
                                                                    <div className="flex-1 h-1.5 bg-slate-200 dark:bg-slate-700 rounded overflow-hidden">
                                                                        <div className="h-full bg-emerald-600" style={{ width: `${Math.min(100, item.collection_rate || 0)}%` }} />
                                                                    </div>
                                                                    <span className="tabular-nums font-bold text-[11px]">{item.collection_rate}%</span>
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                                <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 font-bold">
                                                    <tr>
                                                        <td className="px-4 py-2.5">الإجمالي</td>
                                                        <td className="px-4 py-2.5 tabular-nums">{fmt(studentFeeItemStatement.totals?.billed_total, symbol)}</td>
                                                        <td className="px-4 py-2.5 tabular-nums text-emerald-700">{fmt(studentFeeItemStatement.totals?.paid_total, symbol)}</td>
                                                        <td className="px-4 py-2.5 tabular-nums text-rose-600">{fmt(studentFeeItemStatement.totals?.remaining_total, symbol)}</td>
                                                        <td>—</td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    </div>
                                )}
                            </>
                        )}
                    </div>
                )}

                {/* ==================== SUB-TAB: UNIFIED PARENT ACCOUNT STATEMENT ==================== */}
                {tab === 'parent_statement' && (
                    <div className="space-y-4">
                        {!parentAccountStatement ? (
                            <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-10 text-center">
                                <div className="inline-flex p-3 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-500 mb-3">
                                    <Users size={26} />
                                </div>
                                <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                    اختر ولي أمر لعرض كشف الحساب الموحّد لجميع أبنائه
                                </h3>
                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                    يجمع الكشف كل الفواتير والدفعات والخصومات لجميع الأبناء المرتبطين بولي الأمر في رصيد عائلي واحد مع إمكانية التصدير CSV أو طباعة PDF.
                                </p>
                            </div>
                        ) : (
                            <>
                                {/* Parent Header & Actions */}
                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <h3 className="text-base font-bold text-slate-900 dark:text-white">
                                                {parentAccountStatement.parent.name}
                                            </h3>
                                            <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                                {parentAccountStatement.children.length} {parentAccountStatement.children.length === 1 ? 'ابن' : 'أبناء'}
                                            </span>
                                        </div>
                                        <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                            الجوال: <span className="font-mono tabular-nums" dir="ltr">{parentAccountStatement.parent.phone || '—'}</span>
                                            <span className="mx-2 text-slate-300 dark:text-slate-700">|</span>
                                            الفترة: <span className="font-mono">{filters.from_date || 'من البداية'}</span> ← <span className="font-mono">{filters.to_date || 'حتى تاريخه'}</span>
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap gap-2 shrink-0">
                                        <a
                                            href={`${route('finance.reports.parent-statement.csv', parentAccountStatement.parent.id)}${parentStatementQuery}`}
                                            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 text-xs font-bold transition-colors"
                                        >
                                            <Download size={14} />
                                            تصدير CSV
                                        </a>
                                        <a
                                            href={`${route('finance.reports.parent-statement.pdf', parentAccountStatement.parent.id)}${parentStatementQuery}`}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-slate-900 hover:bg-slate-800 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold transition-colors"
                                        >
                                            <Printer size={14} />
                                            طباعة PDF
                                        </a>
                                    </div>
                                </div>

                                {/* KPI Summary Cards */}
                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">الرصيد الافتتاحي الموحّد</p>
                                        <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                            {fmt(parentAccountStatement.opening_balance, symbol)}
                                        </p>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي المدين (جميع الأبناء)</p>
                                        <p className="text-lg font-bold text-rose-700 dark:text-rose-400 mt-1.5 tabular-nums">
                                            {fmt(parentAccountStatement.total_debit, symbol)}
                                        </p>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                                        <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي الدائن (جميع الأبناء)</p>
                                        <p className="text-lg font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">
                                            {fmt(parentAccountStatement.total_credit, symbol)}
                                        </p>
                                    </div>
                                    <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-300 dark:border-slate-600">
                                        <p className="text-xs font-bold text-slate-600 dark:text-slate-300">الرصيد الختامي العائلي</p>
                                        <p className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">
                                            {fmt(parentAccountStatement.closing_balance, symbol)}
                                        </p>
                                    </div>
                                </div>

                                {/* Children Summary Table */}
                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center gap-2">
                                        <Users size={16} className="text-slate-700 dark:text-slate-300" />
                                        <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                            ملخص أرصدة الأبناء
                                        </h3>
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm text-right">
                                            <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                                <tr>
                                                    <th className="px-4 py-3 whitespace-nowrap">الطالب</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">الصف / الشعبة</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">الرصيد السابق</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">المدين</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">الدائن</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">الرصيد الختامي</th>
                                                    <th className="px-4 py-3 whitespace-nowrap text-center">الحركات</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                                {(parentAccountStatement.children || []).map((child) => (
                                                    <tr key={child.student_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                        <td className="px-4 py-2.5 whitespace-nowrap">
                                                            <div className="flex items-center gap-2">
                                                                <Link
                                                                    href={route('finance.students.show', child.student_id)}
                                                                    className="font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                                                                >
                                                                    {child.student_name}
                                                                </Link>
                                                                {child.is_result_blocked && (
                                                                    <span className="px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800/60 text-[10px] font-bold">
                                                                        محجوب
                                                                    </span>
                                                                )}
                                                            </div>
                                                            <div className="text-[11px] font-mono text-slate-400 tabular-nums">{child.username}</div>
                                                        </td>
                                                        <td className="px-4 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                            {child.grade_name} / {child.division_name}
                                                        </td>
                                                        <td className="px-4 py-2.5 text-xs tabular-nums whitespace-nowrap">{fmt(child.opening_balance, symbol)}</td>
                                                        <td className="px-4 py-2.5 text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">{fmt(child.total_debit, symbol)}</td>
                                                        <td className="px-4 py-2.5 text-xs font-bold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">{fmt(child.total_credit, symbol)}</td>
                                                        <td className="px-4 py-2.5 text-xs font-bold text-slate-900 dark:text-white tabular-nums whitespace-nowrap">{fmt(child.closing_balance, symbol)}</td>
                                                        <td className="px-4 py-2.5 text-center text-xs font-bold tabular-nums">{child.entries_count}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                {/* Unified Ledger Entries Table */}
                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex items-center gap-2">
                                        <FileText size={16} className="text-slate-700 dark:text-slate-300" />
                                        <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                            التسلسل الزمني الموحّد للحركات
                                        </h3>
                                        <span className="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-300 tabular-nums">
                                            {(parentAccountStatement.entries || []).length}
                                        </span>
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm text-right">
                                            <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300">
                                                <tr>
                                                    <th className="px-4 py-3 whitespace-nowrap">#</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">التاريخ</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">الطالب</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">نوع الحركة</th>
                                                    <th className="px-4 py-3">البيان</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">مدين</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">دائن</th>
                                                    <th className="px-4 py-3 whitespace-nowrap">الرصيد التراكمي</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800/80">
                                                <tr className="bg-slate-50/70 dark:bg-slate-800/40 text-xs font-bold text-slate-700 dark:text-slate-200">
                                                    <td colSpan={7} className="px-4 py-2.5">الرصيد الافتتاحي الموحّد قبل الفترة</td>
                                                    <td className="px-4 py-2.5 tabular-nums whitespace-nowrap">{fmt(parentAccountStatement.opening_balance, symbol)}</td>
                                                </tr>
                                                {(parentAccountStatement.entries || []).length === 0 ? (
                                                    <tr>
                                                        <td colSpan={8} className="text-center py-10 text-xs text-slate-500 dark:text-slate-400">
                                                            لا توجد حركات مالية مسجلة لأبناء ولي الأمر ضمن الفترة المحددة
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    (parentAccountStatement.entries || []).map((entry, idx) => {
                                                        const meta = STATEMENT_ENTRY_LABELS[entry.entry_type] || {
                                                            label: entry.entry_type || 'حركة',
                                                            cls: 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                                                        };
                                                        return (
                                                            <tr key={entry.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                                                <td className="px-4 py-2.5 text-xs text-slate-400 tabular-nums">{idx + 1}</td>
                                                                <td className="px-4 py-2.5 font-mono text-xs text-slate-600 dark:text-slate-300 tabular-nums whitespace-nowrap">
                                                                    {entry.entry_date || '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs font-semibold text-slate-800 dark:text-slate-100 whitespace-nowrap">
                                                                    {entry.student_name}
                                                                </td>
                                                                <td className="px-4 py-2.5 whitespace-nowrap">
                                                                    <span className={`inline-flex px-2 py-0.5 rounded text-[11px] font-bold border ${meta.cls}`}>
                                                                        {meta.label}
                                                                    </span>
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs text-slate-700 dark:text-slate-200">
                                                                    {entry.description || '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs font-bold text-rose-700 dark:text-rose-400 tabular-nums whitespace-nowrap">
                                                                    {Number(entry.debit) > 0 ? fmt(entry.debit, symbol) : '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs font-bold text-emerald-700 dark:text-emerald-400 tabular-nums whitespace-nowrap">
                                                                    {Number(entry.credit) > 0 ? fmt(entry.credit, symbol) : '—'}
                                                                </td>
                                                                <td className="px-4 py-2.5 text-xs font-bold text-slate-900 dark:text-white tabular-nums whitespace-nowrap">
                                                                    {fmt(entry.running_balance, symbol)}
                                                                </td>
                                                            </tr>
                                                        );
                                                    })
                                                )}
                                            </tbody>
                                            <tfoot className="bg-slate-50 dark:bg-slate-800/80 border-t border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-900 dark:text-white">
                                                <tr>
                                                    <td colSpan={5} className="px-4 py-3">الإجمالي العام / الرصيد الختامي العائلي</td>
                                                    <td className="px-4 py-3 tabular-nums text-rose-700 dark:text-rose-400 whitespace-nowrap">{fmt(parentAccountStatement.total_debit, symbol)}</td>
                                                    <td className="px-4 py-3 tabular-nums text-emerald-700 dark:text-emerald-400 whitespace-nowrap">{fmt(parentAccountStatement.total_credit, symbol)}</td>
                                                    <td className="px-4 py-3 tabular-nums whitespace-nowrap">{fmt(parentAccountStatement.closing_balance, symbol)}</td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                )}

                {/* TAB: GENERAL REPORTS */}
                {tab === 'general' && (() => {
                    const gs = generalReport?.summary || {};
                    const byGrade = generalReport?.by_grade || [];
                    const gByMethod = generalReport?.by_method || [];
                    const gByFeeItem = generalReport?.by_fee_item || [];
                    const gQuery = new URLSearchParams(
                        Object.entries({
                            branch_id: filters.branch_id,
                            academic_year_id: filters.academic_year_id,
                            from_date: filters.from_date,
                            to_date: filters.to_date,
                        }).filter(([, v]) => v !== '' && v !== null && v !== undefined)
                    ).toString();

                    return (
                        <div className="space-y-4">
                            {/* Toolbar & Quick Navigation */}
                            <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="text-xs font-bold text-slate-700 dark:text-slate-200">
                                        الملخص المالي التنفيذي العام
                                    </span>
                                    <span className="px-2 py-0.5 rounded border border-teal-200 bg-teal-50 text-teal-700 text-[11px] font-bold tabular-nums">
                                        {gs.students_count || 0} طالب مفوتر
                                    </span>
                                    <span className="px-2 py-0.5 rounded border border-slate-200 bg-slate-50 text-slate-600 text-[11px] font-bold tabular-nums">
                                        {gs.invoices_count || 0} فاتورة نشطة
                                    </span>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <a
                                        href={`${route('finance.reports.general.csv')}${gQuery ? `?${gQuery}` : ''}`}
                                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold transition-colors"
                                    >
                                        <Download size={13} /> تصدير CSV
                                    </a>
                                    <a
                                        href={`${route('finance.reports.general.pdf')}${gQuery ? `?${gQuery}` : ''}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition-colors"
                                    >
                                        <Printer size={13} /> طباعة PDF
                                    </a>
                                </div>
                            </div>

                            {/* KPI Grid */}
                            <div className="grid grid-cols-2 lg:grid-cols-6 gap-3">
                                <div className="bg-white dark:bg-slate-900 p-3.5 rounded-lg border border-slate-200 dark:border-slate-700/80 border-t-2 border-t-slate-500">
                                    <p className="text-[11px] font-bold text-slate-500">إجمالي الصافي المفوتر</p>
                                    <p className="text-sm font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{fmt(gs.total_net, symbol)}</p>
                                    <p className="text-[10px] text-slate-400 mt-0.5 tabular-nums">{gs.invoices_count || 0} فاتورة</p>
                                </div>
                                <div className="bg-white dark:bg-slate-900 p-3.5 rounded-lg border border-slate-200 dark:border-slate-700/80 border-t-2 border-t-indigo-500">
                                    <p className="text-[11px] font-bold text-slate-500">الخصومات المعتمدة</p>
                                    <p className="text-sm font-bold text-indigo-700 dark:text-indigo-400 mt-1 tabular-nums">{fmt(gs.approved_discounts_total, symbol)}</p>
                                    <p className="text-[10px] text-slate-400 mt-0.5 tabular-nums">{gs.approved_discounts_count || 0} خصم / منحة</p>
                                </div>
                                <div className="bg-white dark:bg-slate-900 p-3.5 rounded-lg border border-slate-200 dark:border-slate-700/80 border-t-2 border-t-emerald-500">
                                    <p className="text-[11px] font-bold text-slate-500">إجمالي المحصّل</p>
                                    <p className="text-sm font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{fmt(gs.total_paid, symbol)}</p>
                                    <p className="text-[10px] text-emerald-700 font-bold mt-0.5 tabular-nums">نسبة التحصيل: {gs.collection_rate || 0}%</p>
                                </div>
                                <div className="bg-white dark:bg-slate-900 p-3.5 rounded-lg border border-slate-200 dark:border-slate-700/80 border-t-2 border-t-amber-500">
                                    <p className="text-[11px] font-bold text-slate-500">المتبقي للتحصيل</p>
                                    <p className="text-sm font-bold text-amber-700 dark:text-amber-400 mt-1 tabular-nums">{fmt(gs.total_remaining, symbol)}</p>
                                    <p className="text-[10px] text-rose-600 font-semibold mt-0.5 tabular-nums">متأخر: {fmt(gs.overdue_amount, symbol)}</p>
                                </div>
                                <div className="bg-white dark:bg-slate-900 p-3.5 rounded-lg border border-slate-200 dark:border-slate-700/80 border-t-2 border-t-rose-500">
                                    <p className="text-[11px] font-bold text-slate-500">تحصيل الفترة (صافي)</p>
                                    <p className="text-sm font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{fmt(gs.period_net_collected, symbol)}</p>
                                    <p className="text-[10px] text-slate-400 mt-0.5 tabular-nums">استردادات: {fmt(gs.period_refunds_total, symbol)}</p>
                                </div>
                                <div className="bg-white dark:bg-slate-900 p-3.5 rounded-lg border border-slate-200 dark:border-slate-700/80 border-t-2 border-t-teal-500">
                                    <p className="text-[11px] font-bold text-slate-500">كفالات الجهات المانحة</p>
                                    <p className="text-sm font-bold text-teal-700 dark:text-teal-400 mt-1 tabular-nums">{fmt(gs.sponsored_total, symbol)}</p>
                                    <p className="text-[10px] text-slate-400 mt-0.5 tabular-nums">متبقي: {fmt(gs.sponsors_remaining, symbol)}</p>
                                </div>
                            </div>

                            {/* Quick Links */}
                            <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
                                {[
                                    { label: 'فواتير وحسابات الطلاب', href: route('finance.invoices.index', { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id }), Icon: FileText },
                                    { label: 'التحصيل وسندات القبض', href: route('finance.payments.index', { branch_id: filters.branch_id }), Icon: Receipt },
                                    { label: 'إنزال الرسوم والدفعات', href: route('finance.billing.index', { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id }), Icon: Layers },
                                    { label: 'الجهات المانحة والمنح', href: route('finance.sponsors.index', { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id }), Icon: Landmark },
                                ].map(({ label, href, Icon }) => (
                                    <Link
                                        key={label}
                                        href={href}
                                        className="flex items-center justify-between gap-2 px-4 py-3 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 hover:border-teal-400 text-xs font-bold text-slate-700 dark:text-slate-200 transition-colors"
                                    >
                                        <span className="flex items-center gap-2"><Icon size={15} className="text-teal-600" /> {label}</span>
                                        <ArrowRight size={13} className="rotate-180 text-slate-400" />
                                    </Link>
                                ))}
                            </div>

                            {/* Summary by Grade */}
                            <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs text-slate-800 dark:text-slate-100">
                                    ملخص الرسوم والتحصيل حسب الصفوف الدراسية
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-xs text-right">
                                        <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                            <tr>
                                                <th className="px-4 py-2.5">الصف الدراسي</th>
                                                <th className="px-4 py-2.5">عدد الفواتير</th>
                                                <th className="px-4 py-2.5">إجمالي الصافي</th>
                                                <th className="px-4 py-2.5">الخصومات</th>
                                                <th className="px-4 py-2.5">المحصّل</th>
                                                <th className="px-4 py-2.5">المتبقي</th>
                                                <th className="px-4 py-2.5 w-44">نسبة التحصيل</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                            {byGrade.length === 0 ? (
                                                <tr><td colSpan={7} className="text-center py-8 text-slate-400">لا توجد بيانات فواتير للعام المحدد</td></tr>
                                            ) : (
                                                byGrade.map((row) => (
                                                    <tr key={row.grade_name} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                        <td className="px-4 py-2.5 font-bold text-slate-900 dark:text-white">{row.grade_name}</td>
                                                        <td className="px-4 py-2.5 tabular-nums font-semibold">{row.invoices_count}</td>
                                                        <td className="px-4 py-2.5 tabular-nums font-bold">{fmt(row.total_net, symbol)}</td>
                                                        <td className="px-4 py-2.5 tabular-nums text-indigo-700">{fmt(row.total_discount, symbol)}</td>
                                                        <td className="px-4 py-2.5 tabular-nums font-bold text-emerald-700">{fmt(row.total_paid, symbol)}</td>
                                                        <td className="px-4 py-2.5 tabular-nums font-bold text-rose-600">{fmt(row.total_remaining, symbol)}</td>
                                                        <td className="px-4 py-2.5">
                                                            <div className="flex items-center gap-2">
                                                                <div className="flex-1 h-1.5 bg-slate-200 dark:bg-slate-700 rounded overflow-hidden">
                                                                    <div className="h-full bg-emerald-600" style={{ width: `${Math.min(100, row.collection_rate || 0)}%` }} />
                                                                </div>
                                                                <span className="tabular-nums font-bold text-[11px]">{row.collection_rate}%</span>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            {/* Payment Methods & Fee Items */}
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs text-slate-800 dark:text-slate-100">
                                        التحصيل حسب طريقة الدفع (خلال الفترة)
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-xs text-right">
                                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                                <tr>
                                                    <th className="px-4 py-2.5">طريقة الدفع</th>
                                                    <th className="px-4 py-2.5">السندات</th>
                                                    <th className="px-4 py-2.5">الإجمالي</th>
                                                    <th className="px-4 py-2.5">النسبة</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {gByMethod.length === 0 ? (
                                                    <tr><td colSpan={4} className="text-center py-8 text-slate-400">لا توجد سندات قبض خلال الفترة</td></tr>
                                                ) : (
                                                    gByMethod.map((row) => (
                                                        <tr key={row.payment_method}>
                                                            <td className="px-4 py-2.5 font-semibold">{getMethodMeta(row.payment_method).label}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">{row.count}</td>
                                                            <td className="px-4 py-2.5 tabular-nums font-bold text-emerald-700">{fmt(row.total, symbol)}</td>
                                                            <td className="px-4 py-2.5 tabular-nums font-bold">{row.share_percent}%</td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div className="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden">
                                    <div className="px-4 py-3 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs text-slate-800 dark:text-slate-100">
                                        ملخص بنود الرسوم المفوترة
                                    </div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-xs text-right">
                                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80 font-bold text-slate-600 dark:text-slate-300">
                                                <tr>
                                                    <th className="px-4 py-2.5">بند الرسوم</th>
                                                    <th className="px-4 py-2.5">العدد</th>
                                                    <th className="px-4 py-2.5">الإجمالي</th>
                                                    <th className="px-4 py-2.5">النسبة</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {gByFeeItem.length === 0 ? (
                                                    <tr><td colSpan={4} className="text-center py-8 text-slate-400">لا توجد بنود رسوم مسجلة</td></tr>
                                                ) : (
                                                    gByFeeItem.map((row) => (
                                                        <tr key={row.fee_type_name}>
                                                            <td className="px-4 py-2.5 font-semibold">{row.fee_type_name}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">{row.items_count}</td>
                                                            <td className="px-4 py-2.5 tabular-nums font-bold">{fmt(row.total_amount, symbol)}</td>
                                                            <td className="px-4 py-2.5 tabular-nums font-bold">{row.share_percent}%</td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    );
                })()}
                <GeneralBudgetReportsSection
                    tab={tab}
                    revenueBudgetReport={revenueBudgetReport}
                    cashFlowBudgetReport={cashFlowBudgetReport}
                    discountsBudgetReport={discountsBudgetReport}
                    canManageBudgets={canManageBudgets}
                    filters={filters}
                    symbol={symbol}
                />

                <AccountStatementsExtraSection
                    tab={tab}
                    batchStatementsReport={batchStatementsReport}
                    creditBalancesReport={creditBalancesReport}
                    collectorStatementReport={collectorStatementReport}
                    bankStatementReport={bankStatementReport}
                    filters={filters}
                    symbol={symbol}
                />

                {isDiscountTab && (
                    <DiscountsReportSection
                        tab={tab}
                        report={discountsReport}
                        summaryReport={discountsSummaryReport}
                        fixedReport={fixedDiscountsReport}
                        percentageReport={percentageDiscountsReport}
                        variancesReport={percentageVariancesReport}
                        digestSummaryReport={discountsDigestSummaryReport}
                        digestDetailedReport={discountsDigestDetailedReport}
                        withoutDiscountsReport={studentsWithoutDiscountsReport}
                        discountRules={discountRules}
                        academicYears={academicYears}
                        grades={grades}
                        divisions={divisions}
                        filters={filters}
                        symbol={symbol}
                        onApplyFilter={applyFilter}
                    />
                )}

                {isAuditTab && (
                    <AuditExecutiveReportsSection
                        tab={tab}
                        canSwitchBranches={canViewBranchesComparison}
                        branchesComparisonReport={branchesComparisonReport}
                        voidedRefundsReport={voidedRefundsReport}
                        transfersReport={transfersReport}
                        financialHoldsReport={financialHoldsReport}
                        academicYears={academicYears}
                        grades={grades}
                        divisions={divisions}
                        collectors={collectors}
                        filters={filters}
                        symbol={symbol}
                        onApplyFilter={applyFilter}
                    />
                )}
            </div>

            {/* Bulk Remind Confirmation Modal (replaces window.confirm) */}
            {showRemindModal && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
                    onClick={() => setShowRemindModal(false)}
                >
                    <form
                        onSubmit={submitBulkRemind}
                        onClick={(e) => e.stopPropagation()}
                        className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-md border border-slate-200 dark:border-slate-700 overflow-hidden"
                    >
                        <div className="px-6 py-4 bg-amber-50/70 dark:bg-amber-950/30 border-b border-amber-200/70 dark:border-amber-800/50 flex items-center justify-between">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 rounded-md bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300">
                                    <Bell size={18} />
                                </div>
                                <div>
                                    <h3 className="font-extrabold text-slate-900 dark:text-white text-sm">
                                        تأكيد إرسال تذكير جماعي
                                    </h3>
                                    <p className="text-[11px] text-amber-800 dark:text-amber-300 font-semibold">
                                        إشعارات متأخرات الأقساط لأولياء الأمور
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowRemindModal(false)}
                                className="p-1.5 rounded-md text-slate-400 hover:text-slate-600 hover:bg-amber-100/70 dark:hover:bg-slate-800 transition-colors"
                            >
                                <X size={17} />
                            </button>
                        </div>

                        <div className="p-6 space-y-4">
                            <p className="text-sm text-slate-700 dark:text-slate-200 leading-relaxed">
                                سيتم إرسال إشعار تذكير بالمتأخرات إلى أولياء أمور الطلاب الذين تجاوزت مدة تأخر أقساطهم{' '}
                                <strong className="text-amber-700 dark:text-amber-300 tabular-nums">{remindMinDays} يوم</strong>.
                            </p>
                            <div className="grid grid-cols-2 gap-3 p-3.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700 text-xs">
                                <div>
                                    <span className="text-slate-400 block">عدد الطلاب المستهدفين</span>
                                    <span className="font-extrabold text-slate-900 dark:text-white text-base tabular-nums mt-0.5 block">
                                        {remindCandidateCount} طالب
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-400 block">الحد الأدنى للتأخير</span>
                                    <span className="font-extrabold text-amber-600 dark:text-amber-400 text-base tabular-nums mt-0.5 block">
                                        +{remindMinDays} يوم
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-2 px-6 py-4 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200/70 dark:border-slate-800">
                            <button
                                type="button"
                                onClick={() => setShowRemindModal(false)}
                                className="px-4 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={sendingRemind || remindCandidateCount === 0}
                                className="inline-flex items-center gap-1.5 px-5 py-2 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {sendingRemind && <RefreshCw size={14} className="animate-spin" />}
                                {sendingRemind ? 'جارٍ الإرسال...' : 'تأكيد الإرسال'}
                            </button>
                        </div>
                    </form>
                </div>
            )}

            {/* Non-Payers Bulk Remind Modal */}
            {showNonPayersRemindModal && (
                <div
                    className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
                    onClick={() => setShowNonPayersRemindModal(false)}
                >
                    <form
                        onSubmit={submitNonPayersRemind}
                        onClick={(e) => e.stopPropagation()}
                        className="bg-white dark:bg-slate-900 rounded-[10px] w-full max-w-md border border-slate-200 dark:border-slate-700 overflow-hidden"
                    >
                        <div className="px-5 py-4 bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 rounded-md bg-amber-50 dark:bg-amber-900/40 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-800/60">
                                    <Bell size={16} />
                                </div>
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        تذكير جماعي للذين لم يدفعوا نهائياً
                                    </h3>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400">
                                        إرسال إشعار سداد لأولياء أمور الطلاب في هذا الكشف
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setShowNonPayersRemindModal(false)}
                                className="p-1.5 rounded text-slate-400 hover:text-slate-600 hover:bg-slate-200/60 dark:hover:bg-slate-700 transition-colors"
                            >
                                <X size={16} />
                            </button>
                        </div>

                        <div className="p-5 space-y-4">
                            <p className="text-sm text-slate-700 dark:text-slate-200 leading-relaxed">
                                سيتم إرسال إشعار تذكير بالسداد إلى أولياء أمور{' '}
                                <strong className="text-slate-900 dark:text-white tabular-nums">{nonPayersStudents.length} طالب</strong>{' '}
                                من الذين لم يُسجّل لهم أي سداد حتى الآن.
                            </p>
                            <div className="grid grid-cols-2 gap-3 p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs">
                                <div>
                                    <span className="text-slate-500 dark:text-slate-400 block">عدد الطلاب المستهدفين</span>
                                    <span className="font-bold text-slate-900 dark:text-white text-base tabular-nums mt-0.5 block">
                                        {nonPayersStudents.length} طالب
                                    </span>
                                </div>
                                <div>
                                    <span className="text-slate-500 dark:text-slate-400 block">إجمالي المستحق</span>
                                    <span className="font-bold text-rose-700 dark:text-rose-400 text-sm tabular-nums mt-1 block">
                                        {fmt(nonPayersTotals.total_billed, symbol)}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div className="flex items-center justify-end gap-2 px-5 py-3.5 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-700">
                            <button
                                type="button"
                                onClick={() => setShowNonPayersRemindModal(false)}
                                className="px-4 py-2 rounded-md border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                            >
                                إلغاء
                            </button>
                            <button
                                type="submit"
                                disabled={sendingNonPayersRemind || nonPayersStudents.length === 0}
                                className="inline-flex items-center gap-1.5 px-5 py-2 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {sendingNonPayersRemind && <RefreshCw size={14} className="animate-spin" />}
                                {sendingNonPayersRemind ? 'جارٍ الإرسال...' : 'تأكيد الإرسال'}
                            </button>
                        </div>
                    </form>
                </div>
            )}
        </AdminLayout>
    );
}
