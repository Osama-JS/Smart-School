import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    AlertCircle,
    AlertTriangle,
    Award,
    Ban,
    Building2,
    CheckCircle2,
    Download,
    Eye,
    FileSpreadsheet,
    FileText,
    Landmark,
    PauseCircle,
    Pencil,
    PlayCircle,
    Plus,
    Power,
    Printer,
    Receipt,
    RefreshCw,
    Search,
    UserPlus,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import FinanceSelect from '@/Components/Finance/FinanceSelect';
import FinanceDateInput from '@/Components/Finance/FinanceDateInput';

const fmt = (v, symbol = 'ريال') =>
    `${Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${symbol}`;

const SPONSOR_TYPES = {
    charity: 'مؤسسة / جمعية خيرية',
    company: 'شركة / قطاع خاص',
    government: 'جهة حكومية',
    individual: 'متبرع فرد',
};

const cardCls = 'bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-700/80 shadow-sm';
const inputCls =
    'w-full rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition-colors duration-150';
const labelCls = 'block text-[11px] font-bold text-slate-600 dark:text-slate-400 mb-1';

const FieldError = ({ message }) =>
    message ? <p className="text-[11px] font-semibold text-rose-600 mt-1">{message}</p> : null;

function ModalShell({ title, subtitle, size = 'md', onClose, children }) {
    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-[2px]" onClick={onClose}>
            <div onClick={(e) => e.stopPropagation()} className={`bg-white dark:bg-slate-900 rounded-[10px] w-full ${size === 'lg' ? 'max-w-2xl' : 'max-w-lg'} max-h-[92vh] flex flex-col shadow-lg border border-slate-200 dark:border-slate-700/80 overflow-hidden`}>
                <div className="px-5 py-3.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 flex items-center justify-between gap-3">
                    <div>
                        <h3 className="font-bold text-slate-900 dark:text-white text-sm">{title}</h3>
                        {subtitle && <p className="text-[11px] text-slate-500 mt-0.5">{subtitle}</p>}
                    </div>
                    <button type="button" onClick={onClose} className="p-1.5 rounded text-slate-400 hover:bg-slate-200/70 dark:hover:bg-slate-700"><X size={16} /></button>
                </div>
                <div className="p-5 overflow-y-auto">{children}</div>
            </div>
        </div>
    );
}

export default function FinanceSponsorsIndex({
    sponsors = [],
    sponsorships = [],
    summaryStatement = { totals: {}, rows: [] },
    detailedStatement = null,
    students = [],
    studentInvoices = {},
    feeTypes = [],
    activeSponsorshipsBySponsor = {},
    academicYears = [],
    setting,
    branches = [],
    canSwitchBranches = false,
    canManage = false,
    can = {},
    filters = {},
}) {
    const canManageSponsors = Boolean(can.manage_sponsors ?? canManage);
    const canManageSponsorships = Boolean(can.manage_sponsorships ?? canManage);
    const canManagePayments = Boolean(can.manage_payments ?? canManage);
    const { flash = {} } = usePage().props;
    const symbol = setting?.currency_symbol || 'ريال';
    const today = new Date().toISOString().slice(0, 10);
    const activeBanks = useMemo(
        () => (setting?.bank_accounts || []).filter((a) => a && String(a.bank_name || '').trim() !== '' && a.is_active !== false),
        [setting?.bank_accounts]
    );

    const [tab, setTab] = useState(filters.tab || 'sponsors');
    const [dismissedFlash, setDismissedFlash] = useState(false);
    const [searchInput, setSearchInput] = useState(filters.search || '');
    const [studentSearch, setStudentSearch] = useState('');
    const [bulkStudentSearch, setBulkStudentSearch] = useState('');

    const [sponsorModal, setSponsorModal] = useState(null); // null | 'create' | sponsorObj
    const [assignModal, setAssignModal] = useState(false);
    const [bulkAssignModal, setBulkAssignModal] = useState(false);
    const [paymentSponsor, setPaymentSponsor] = useState(null);
    const [manualBank, setManualBank] = useState(false);
    const [cancelTarget, setCancelTarget] = useState(null);
    const [voidTarget, setVoidTarget] = useState(null);

    const sponsorForm = useForm({
        branch_id: filters.branch_id,
        name: '',
        code: '',
        sponsor_type: 'charity',
        contact_person: '',
        phone: '',
        email: '',
        address: '',
        annual_budget_cap: '',
        notes: '',
    });

    const assignForm = useForm({
        branch_id: filters.branch_id,
        sponsor_id: '',
        student_id: '',
        academic_year_id: filters.academic_year_id || '',
        invoice_id: '',
        coverage_type: 'percentage',
        coverage_value: '',
        applicable_fee_type_ids: [],
        start_date: today,
        notes: '',
    });

    const bulkAssignForm = useForm({
        branch_id: filters.branch_id,
        sponsor_id: '',
        academic_year_id: filters.academic_year_id || '',
        student_ids: [],
        coverage_type: 'percentage',
        coverage_value: '',
        applicable_fee_type_ids: [],
        start_date: today,
        notes: '',
    });

    const payForm = useForm({
        academic_year_id: filters.academic_year_id || '',
        sponsorship_id: '',
        amount: '',
        payment_method: 'bank_transfer',
        payment_date: today,
        bank_name: '',
        reference_no: '',
        notes: '',
    });

    const cancelForm = useForm({ cancel_reason: '' });
    const voidForm = useForm({ void_reason: '' });

    useEffect(() => setDismissedFlash(false), [flash?.success, flash?.error]);
    useEffect(() => setTab(filters.tab || 'sponsors'), [filters.tab]);
    useEffect(() => setSearchInput(filters.search || ''), [filters.search]);

    useEffect(() => {
        sponsorForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
        }));
        assignForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: filters.academic_year_id || prev.academic_year_id || '',
        }));
        bulkAssignForm.setData((prev) => ({
            ...prev,
            branch_id: filters.branch_id,
            academic_year_id: filters.academic_year_id || prev.academic_year_id || '',
        }));
        payForm.setData((prev) => ({
            ...prev,
            academic_year_id: filters.academic_year_id || prev.academic_year_id || '',
        }));
    }, [filters.branch_id, filters.academic_year_id]);

    const applyFilters = (overrides = {}) => {
        const next = { ...filters, tab, ...overrides };
        Object.keys(next).forEach((k) => {
            if (next[k] === '' || next[k] === null || next[k] === undefined) delete next[k];
        });
        router.get(route('finance.sponsors.index'), next, { preserveState: true, preserveScroll: true });
    };

    const openCreateSponsor = () => {
        sponsorForm.clearErrors();
        sponsorForm.setData({
            branch_id: filters.branch_id,
            name: '',
            code: '',
            sponsor_type: 'charity',
            contact_person: '',
            phone: '',
            email: '',
            address: '',
            annual_budget_cap: '',
            notes: '',
        });
        setSponsorModal('create');
    };

    const openEditSponsor = (sp) => {
        sponsorForm.clearErrors();
        sponsorForm.setData({
            branch_id: filters.branch_id,
            name: sp.name || '',
            code: sp.code || '',
            sponsor_type: sp.sponsor_type || 'charity',
            contact_person: sp.contact_person || '',
            phone: sp.phone || '',
            email: sp.email || '',
            address: sp.address || '',
            annual_budget_cap: sp.annual_budget_cap ?? '',
            notes: sp.notes || '',
        });
        setSponsorModal(sp);
    };

    const submitSponsor = (e) => {
        e.preventDefault();
        if (sponsorModal === 'create') {
            sponsorForm.post(route('finance.sponsors.store'), {
                preserveScroll: true,
                onSuccess: () => setSponsorModal(null),
            });
        } else {
            sponsorForm.put(route('finance.sponsors.update', sponsorModal.id), {
                preserveScroll: true,
                onSuccess: () => setSponsorModal(null),
            });
        }
    };

    const filteredStudents = useMemo(() => {
        const q = studentSearch.trim().toLowerCase();
        if (!q) return students.slice(0, 60);
        return students.filter((s) => `${s.name} ${s.username || ''}`.toLowerCase().includes(q)).slice(0, 60);
    }, [students, studentSearch]);

    const availableInvoices = useMemo(() => {
        const list = studentInvoices[String(assignForm.data.student_id)] || [];
        if (!assignForm.data.academic_year_id) return list;
        return list.filter((i) => String(i.academic_year_id) === String(assignForm.data.academic_year_id));
    }, [studentInvoices, assignForm.data.student_id, assignForm.data.academic_year_id]);

    const selectedInvoice = useMemo(() => {
        if (assignForm.data.invoice_id) {
            return availableInvoices.find((i) => String(i.id) === String(assignForm.data.invoice_id)) || null;
        }
        return availableInvoices[0] || null;
    }, [availableInvoices, assignForm.data.invoice_id]);

    const selectedStudent = useMemo(
        () => students.find((s) => String(s.id) === String(assignForm.data.student_id)) || null,
        [students, assignForm.data.student_id]
    );

    const computeCoverageForInvoice = (invoice, coverageType, coverageValue, feeTypeIds = []) => {
        if (!invoice || !coverageValue) return { amount: 0, base: 0, hasFeeMatch: true };
        const val = Number(coverageValue || 0);
        if (val <= 0) return { amount: 0, base: 0, hasFeeMatch: true };
        const rem = Number(invoice.remaining_balance || 0);
        const net = Number(invoice.net_total || 0);
        const hasFilter = Array.isArray(feeTypeIds) && feeTypeIds.length > 0;
        let feeBase = null;
        if (hasFilter) {
            const set = new Set(feeTypeIds.map((id) => Number(id)));
            feeBase = (invoice.items || [])
                .filter((it) => set.has(Number(it.fee_type_id)))
                .reduce((acc, it) => acc + Number(it.line_total || 0), 0);
            feeBase = Math.round(feeBase * 100) / 100;
            if (feeBase <= 0) return { amount: 0, base: 0, hasFeeMatch: false };
        }
        if (coverageType === 'percentage') {
            const base = feeBase !== null ? feeBase : net;
            return {
                amount: Math.min(rem, Math.round(base * (val / 100) * 100) / 100),
                base,
                hasFeeMatch: true,
            };
        }
        const maxAllowed = feeBase !== null ? Math.min(feeBase, rem) : rem;
        return {
            amount: Math.min(maxAllowed, val),
            base: feeBase !== null ? feeBase : rem,
            hasFeeMatch: true,
        };
    };

    const previewCoverage = useMemo(
        () =>
            computeCoverageForInvoice(
                selectedInvoice,
                assignForm.data.coverage_type,
                assignForm.data.coverage_value,
                assignForm.data.applicable_fee_type_ids
            ),
        [selectedInvoice, assignForm.data.coverage_type, assignForm.data.coverage_value, assignForm.data.applicable_fee_type_ids]
    );
    const previewSponsoredAmount = previewCoverage.amount;

    const feeTypeNameMap = useMemo(() => {
        const m = {};
        feeTypes.forEach((ft) => { m[Number(ft.id)] = ft.name; });
        return m;
    }, [feeTypes]);

    const toggleFeeTypeInForm = (form, feeTypeId) => {
        const id = Number(feeTypeId);
        const current = Array.isArray(form.data.applicable_fee_type_ids) ? form.data.applicable_fee_type_ids : [];
        const exists = current.includes(id);
        form.setData('applicable_fee_type_ids', exists ? current.filter((x) => x !== id) : [...current, id]);
    };

    const summaryTotals = summaryStatement?.totals || {};
    const summaryRows = summaryStatement?.rows || [];
    const sponsorStatsMap = useMemo(() => {
        const m = {};
        summaryRows.forEach((r) => { m[r.sponsor_id] = r; });
        return m;
    }, [summaryRows]);

    const bulkFilteredStudents = useMemo(() => {
        const q = bulkStudentSearch.trim().toLowerCase();
        const yearId = bulkAssignForm.data.academic_year_id;
        return students
            .filter((s) => !q || `${s.name} ${s.username || ''}`.toLowerCase().includes(q))
            .map((s) => {
                const invs = studentInvoices[String(s.id)] || [];
                const yearInvs = yearId ? invs.filter((i) => String(i.academic_year_id) === String(yearId)) : invs;
                const inv = yearInvs[0] || null;
                return { ...s, latestInvoice: inv };
            })
            .slice(0, 120);
    }, [students, bulkStudentSearch, studentInvoices, bulkAssignForm.data.academic_year_id]);

    const bulkEstimate = useMemo(() => {
        const selectedSet = new Set(bulkAssignForm.data.student_ids.map((id) => Number(id)));
        const yearId = bulkAssignForm.data.academic_year_id;
        let total = 0;
        let eligibleCount = 0;
        let noInvoiceCount = 0;
        students.forEach((s) => {
            if (!selectedSet.has(Number(s.id))) return;
            const invs = studentInvoices[String(s.id)] || [];
            const yearInvs = yearId ? invs.filter((i) => String(i.academic_year_id) === String(yearId)) : invs;
            const inv = yearInvs[0] || null;
            if (!inv) {
                noInvoiceCount++;
                return;
            }
            const res = computeCoverageForInvoice(
                inv,
                bulkAssignForm.data.coverage_type,
                bulkAssignForm.data.coverage_value,
                bulkAssignForm.data.applicable_fee_type_ids
            );
            if (res.hasFeeMatch && res.amount > 0) {
                eligibleCount++;
                total += res.amount;
            }
        });
        return { total: Math.round(total * 100) / 100, eligibleCount, noInvoiceCount };
    }, [
        students,
        studentInvoices,
        bulkAssignForm.data.student_ids,
        bulkAssignForm.data.academic_year_id,
        bulkAssignForm.data.coverage_type,
        bulkAssignForm.data.coverage_value,
        bulkAssignForm.data.applicable_fee_type_ids,
    ]);

    const openBulkAssignModal = () => {
        bulkAssignForm.clearErrors();
        setBulkStudentSearch('');
        bulkAssignForm.setData({
            branch_id: filters.branch_id,
            sponsor_id: filters.sponsor_id || '',
            academic_year_id: filters.academic_year_id || '',
            student_ids: [],
            coverage_type: 'percentage',
            coverage_value: '',
            applicable_fee_type_ids: [],
            start_date: today,
            notes: '',
        });
        setBulkAssignModal(true);
    };

    const toggleBulkStudent = (studentId) => {
        const id = Number(studentId);
        const current = bulkAssignForm.data.student_ids || [];
        bulkAssignForm.setData('student_ids', current.includes(id) ? current.filter((x) => x !== id) : [...current, id]);
    };

    const selectAllVisibleBulkStudents = () => {
        const visibleIds = bulkFilteredStudents.filter((s) => !!s.latestInvoice).map((s) => Number(s.id));
        const merged = Array.from(new Set([...(bulkAssignForm.data.student_ids || []), ...visibleIds]));
        bulkAssignForm.setData('student_ids', merged);
    };

    const openPaymentModal = (sp) => {
        payForm.clearErrors();
        setManualBank(false);
        payForm.setData({
            academic_year_id: filters.academic_year_id || '',
            sponsorship_id: '',
            amount: '',
            payment_method: 'bank_transfer',
            payment_date: today,
            bank_name: '',
            reference_no: '',
            notes: '',
        });
        setPaymentSponsor(sp);
    };

    const submitPayment = (e) => {
        e.preventDefault();
        if (!paymentSponsor) return;
        payForm.post(route('finance.sponsors.payments.store', paymentSponsor.id), {
            preserveScroll: true,
            onSuccess: () => setPaymentSponsor(null),
        });
    };

    const paymentSponsorStats = paymentSponsor ? (sponsorStatsMap[paymentSponsor.id] || {}) : {};
    const paymentSponsorRemaining = Number(paymentSponsorStats.total_remaining || 0);
    const paymentSponsorSponsorships = paymentSponsor ? (activeSponsorshipsBySponsor[String(paymentSponsor.id)] || []) : [];
    const selectedPaymentSponsorship = paymentSponsorSponsorships.find((s) => String(s.id) === String(payForm.data.sponsorship_id)) || null;
    const quickFillAmount = selectedPaymentSponsorship
        ? Number(selectedPaymentSponsorship.remaining_amount || 0)
        : Math.max(0, paymentSponsorRemaining);
    const isAdvancePayment =
        paymentSponsor && Number(payForm.data.amount || 0) > Math.max(0, paymentSponsorRemaining) + 0.001;

    const sponsorshipStatusBadge = (status) => {
        if (status === 'completed') return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-900/25 dark:text-emerald-300';
        if (status === 'cancelled') return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-900/25 dark:text-rose-300';
        if (status === 'suspended') return 'bg-slate-100 text-slate-700 border-slate-300 dark:bg-slate-800 dark:text-slate-300';
        return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-900/25 dark:text-amber-300';
    };

    const sponsorshipStatusLabel = (status) => ({ active: 'نشطة', completed: 'مسددة', suspended: 'معلقة', cancelled: 'ملغاة' }[status] || status);

    return (
        <AdminLayout activeMenu="الجهات المانحة والمنح">
            <Head title="الجهات المانحة والمنح الدراسية" />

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
                    <div className="flex items-center gap-3">
                        <div className="p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-900/30 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/60">
                            <Award size={22} />
                        </div>
                        <div>
                            <h1 className="text-lg sm:text-xl font-bold text-slate-900 dark:text-white">الجهات المانحة والمنح الدراسية</h1>
                            <p className="text-xs text-slate-500 mt-0.5">تسجيل المؤسسات المانحة، ربط الطلاب بالكفالات، وكشوفات الحساب المختصرة والتفصيلية.</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {canSwitchBranches && branches.length > 1 && (
                            <div className="relative">
                                <Building2 size={14} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                <FinanceSelect value={filters.branch_id || ''} onChange={(e) => applyFilters({ branch_id: e.target.value, sponsor_id: '' })} className="pr-8 pl-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold">
                                    {branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                                </FinanceSelect>
                            </div>
                        )}
                        <FinanceSelect value={filters.academic_year_id || ''} onChange={(e) => applyFilters({ academic_year_id: e.target.value })} className="px-3 py-2 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold">
                            <option value="">كل السنوات</option>
                            {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                        </FinanceSelect>
                        {(canManageSponsors || canManageSponsorships) && (
                            <>
                                {canManageSponsors && (
                                    <button type="button" onClick={openCreateSponsor} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                                        <Plus size={14} /> جهة مانحة جديدة
                                    </button>
                                )}
                                {canManageSponsorships && (
                                    <button type="button" onClick={() => { assignForm.clearErrors(); assignForm.setData({ ...assignForm.data, branch_id: filters.branch_id, academic_year_id: filters.academic_year_id || '' }); setAssignModal(true); }} className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">
                                        <Users size={14} /> ربط طالب بمنحة
                                    </button>
                                )}
                            </>
                        )}
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
                    <div className={`${cardCls} p-3.5`}><p className="text-[11px] font-bold text-slate-500">عدد الجهات</p><p className="text-xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{summaryTotals.sponsors_count || 0}</p></div>
                    <div className={`${cardCls} p-3.5`}><p className="text-[11px] font-bold text-slate-500">الطلاب المكفولون</p><p className="text-xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">{summaryTotals.students_count || 0}</p></div>
                    <div className={`${cardCls} p-3.5`}><p className="text-[11px] font-bold text-slate-500">إجمالي الكفالات</p><p className="text-sm font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmt(summaryTotals.total_sponsored, symbol)}</p></div>
                    <div className={`${cardCls} p-3.5`}><p className="text-[11px] font-bold text-slate-500">المحصّل من الجهات</p><p className="text-sm font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums">{fmt(summaryTotals.total_paid, symbol)}</p></div>
                    <div className={`${cardCls} p-3.5`}><p className="text-[11px] font-bold text-slate-500">المتبقي المستحق</p><p className="text-sm font-bold text-rose-600 dark:text-rose-400 mt-1.5 tabular-nums">{fmt(summaryTotals.total_remaining, symbol)}</p></div>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap p-1 rounded-md bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700/80 w-fit gap-1">
                    {[
                        { key: 'sponsors', label: 'الجهات المانحة', Icon: Landmark },
                        { key: 'students', label: 'ربط الطلاب بالجهات', Icon: Users },
                        { key: 'summary', label: 'كشف حساب مختصر', Icon: FileSpreadsheet },
                        { key: 'detailed', label: 'كشف حساب تفصيلي', Icon: FileText },
                    ].map(({ key, label, Icon }) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => { setTab(key); applyFilters({ tab: key }); }}
                            className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded text-xs font-bold transition-colors duration-150 ${
                                tab === key
                                    ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-400 shadow-sm border border-slate-200/80 dark:border-slate-700'
                                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                            }`}
                        >
                            <Icon size={14} /> {label}
                        </button>
                    ))}
                </div>

                {/* TAB 1: SPONSORS */}
                {tab === 'sponsors' && (
                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="p-3.5 border-b border-slate-200 dark:border-slate-700/80 flex flex-wrap gap-2 items-center justify-between">
                            <div className="flex gap-1.5 flex-1 max-w-md">
                                <div className="relative flex-1">
                                    <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                                    <input value={searchInput} onChange={(e) => setSearchInput(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && applyFilters({ search: searchInput })} placeholder="بحث باسم الجهة أو الكود..." className={`${inputCls} pr-8 text-xs`} />
                                </div>
                                <button type="button" onClick={() => applyFilters({ search: searchInput })} className="px-3 py-2 rounded-md bg-emerald-600 text-white text-xs font-bold">بحث</button>
                            </div>
                            <FinanceSelect value={filters.sponsor_type || ''} onChange={(e) => applyFilters({ sponsor_type: e.target.value })} className={`${inputCls} text-xs w-48`}>
                                <option value="">كل الأنواع</option>
                                {Object.entries(SPONSOR_TYPES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                            </FinanceSelect>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3">الجهة المانحة</th>
                                        <th className="px-4 py-3">النوع</th>
                                        <th className="px-4 py-3">التواصل</th>
                                        <th className="px-4 py-3">الطلاب</th>
                                        <th className="px-4 py-3">إجمالي الكفالات</th>
                                        <th className="px-4 py-3">السقف السنوي والاستهلاك</th>
                                        <th className="px-4 py-3">المتبقي</th>
                                        <th className="px-4 py-3">الحالة</th>
                                        <th className="px-4 py-3 text-center">إجراءات</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {sponsors.length === 0 ? (
                                        <tr><td colSpan={9} className="text-center py-12 text-slate-400">لا توجد جهات مانحة مسجلة بعد</td></tr>
                                    ) : (
                                        sponsors.map((sp) => {
                                            const st = sponsorStatsMap[sp.id] || {};
                                            const cap = st.annual_budget_cap ? Number(st.annual_budget_cap) : null;
                                            const pct = st.budget_percent !== null && st.budget_percent !== undefined ? Number(st.budget_percent) : null;
                                            const barColor = pct >= 100 ? 'bg-rose-600' : pct >= 85 ? 'bg-amber-500' : 'bg-emerald-600';
                                            return (
                                                <tr key={sp.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                    <td className="px-4 py-3">
                                                        <div className="font-bold text-slate-900 dark:text-white">{sp.name}</div>
                                                        {sp.code && <div className="text-[10px] font-mono text-slate-400">{sp.code}</div>}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs">{SPONSOR_TYPES[sp.sponsor_type] || sp.sponsor_type}</td>
                                                    <td className="px-4 py-3 text-xs">
                                                        <div>{sp.contact_person || '—'}</div>
                                                        <div className="font-mono text-[11px] text-slate-400">{sp.phone || ''}</div>
                                                    </td>
                                                    <td className="px-4 py-3 font-bold tabular-nums">{st.students_count || 0}</td>
                                                    <td className="px-4 py-3 text-xs font-bold tabular-nums">{fmt(st.total_sponsored, symbol)}</td>
                                                    <td className="px-4 py-3 w-44">
                                                        {cap ? (
                                                            <div className="space-y-1">
                                                                <div className="flex items-center justify-between text-[10px] font-bold tabular-nums text-slate-600 dark:text-slate-300">
                                                                    <span>{fmt(st.budget_used, symbol)}</span>
                                                                    <span className={pct >= 100 ? 'text-rose-600' : pct >= 85 ? 'text-amber-600' : 'text-emerald-700'}>{pct}%</span>
                                                                </div>
                                                                <div className="h-1.5 w-full bg-slate-200 dark:bg-slate-700 rounded overflow-hidden">
                                                                    <div className={`h-full ${barColor}`} style={{ width: `${Math.min(100, pct || 0)}%` }} />
                                                                </div>
                                                                <div className="text-[10px] text-slate-400 tabular-nums">السقف: {fmt(cap, symbol)}</div>
                                                            </div>
                                                        ) : (
                                                            <span className="text-[11px] text-slate-400">غير محدد</span>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3 text-xs font-bold tabular-nums text-rose-600">{fmt(st.total_remaining, symbol)}</td>
                                                    <td className="px-4 py-3">
                                                        <span className={`px-2 py-0.5 rounded border text-[10px] font-bold ${sp.is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200'}`}>
                                                            {sp.is_active ? 'مفعّلة' : 'موقوفة'}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex items-center justify-center gap-1 whitespace-nowrap">
                                                            {canManagePayments && (
                                                                <button type="button" onClick={() => openPaymentModal(sp)} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold">
                                                                    <Wallet size={11} /> دفعة
                                                                </button>
                                                            )}
                                                            {canManageSponsors && (
                                                                <>
                                                                    <button type="button" onClick={() => openEditSponsor(sp)} className="p-1.5 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 border border-slate-200 dark:border-slate-700" title="تعديل">
                                                                        <Pencil size={12} />
                                                                    </button>
                                                                    <button type="button" onClick={() => router.post(route('finance.sponsors.toggle', sp.id), {}, { preserveScroll: true })} className="p-1.5 rounded bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200" title="تفعيل/إيقاف">
                                                                        <Power size={12} />
                                                                    </button>
                                                                </>
                                                            )}
                                                            <a href={route('finance.sponsors.students-list.pdf', { sponsor: sp.id, academic_year_id: filters.academic_year_id || undefined })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[11px] font-bold" title="كشف الطلاب المكفولين PDF">
                                                                <Printer size={11} /> كشف الطلاب
                                                            </a>
                                                            <button type="button" onClick={() => { setTab('detailed'); applyFilters({ tab: 'detailed', sponsor_id: sp.id }); }} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-bold">
                                                                <Eye size={11} /> كشف
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {/* TAB 2: SPONSORED STUDENTS */}
                {tab === 'students' && (
                    <div className={`${cardCls} overflow-hidden`}>
                        <div className="p-3.5 border-b border-slate-200 dark:border-slate-700/80 flex flex-wrap gap-2 items-center justify-between">
                            <div className="flex flex-wrap gap-2 items-center">
                                <FinanceSelect value={filters.sponsor_id || ''} onChange={(e) => applyFilters({ sponsor_id: e.target.value })} className={`${inputCls} text-xs w-56`}>
                                    <option value="">كل الجهات المانحة</option>
                                    {sponsors.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </FinanceSelect>
                                <FinanceSelect value={filters.status || ''} onChange={(e) => applyFilters({ status: e.target.value })} className={`${inputCls} text-xs w-40`}>
                                    <option value="">كل الحالات</option>
                                    <option value="active">نشطة</option>
                                    <option value="suspended">معلقة</option>
                                    <option value="completed">مسددة</option>
                                    <option value="cancelled">ملغاة</option>
                                </FinanceSelect>
                            </div>
                            {canManageSponsorships && (
                                <button type="button" onClick={openBulkAssignModal} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold">
                                    <UserPlus size={14} /> ربط جماعي للطلاب
                                </button>
                            )}
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                    <tr>
                                        <th className="px-4 py-3">الطالب</th>
                                        <th className="px-4 py-3">الجهة المانحة</th>
                                        <th className="px-4 py-3">الفاتورة</th>
                                        <th className="px-4 py-3">التغطية</th>
                                        <th className="px-4 py-3">المبلغ المكفول</th>
                                        <th className="px-4 py-3">المدفوع</th>
                                        <th className="px-4 py-3">المتبقي</th>
                                        <th className="px-4 py-3">الحالة</th>
                                        <th className="px-4 py-3 text-center">إجراء</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {sponsorships.length === 0 ? (
                                        <tr><td colSpan={9} className="text-center py-12 text-slate-400">لا توجد كفالات طلاب مسجلة</td></tr>
                                    ) : (
                                        sponsorships.map((sp) => (
                                            <tr key={sp.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                <td className="px-4 py-3">
                                                    <Link href={route('finance.students.show', sp.student_id)} className="font-bold text-slate-900 dark:text-white hover:text-emerald-600 hover:underline">
                                                        {sp.student?.user?.name || '—'}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 text-xs font-semibold">{sp.sponsor?.name || '—'}</td>
                                                <td className="px-4 py-3 font-mono text-xs text-slate-500">{sp.invoice?.invoice_number || '—'}</td>
                                                <td className="px-4 py-3 text-xs font-bold tabular-nums">
                                                    <div>{sp.coverage_type === 'percentage' ? `${sp.coverage_value}%` : fmt(sp.coverage_value, symbol)}</div>
                                                    {Array.isArray(sp.applicable_fee_type_ids) && sp.applicable_fee_type_ids.length > 0 && (
                                                        <div className="text-[10px] font-normal text-indigo-600 dark:text-indigo-400 mt-0.5">
                                                            {sp.applicable_fee_type_ids.map((id) => feeTypeNameMap[Number(id)] || `#${id}`).join('، ')}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs">{fmt(sp.sponsored_amount, symbol)}</td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs text-emerald-700">{fmt(sp.paid_amount, symbol)}</td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs text-rose-600">{fmt(sp.remaining_amount, symbol)}</td>
                                                <td className="px-4 py-3">
                                                    <span className={`px-2 py-0.5 rounded border text-[10px] font-bold ${sponsorshipStatusBadge(sp.status)}`}>{sponsorshipStatusLabel(sp.status)}</span>
                                                </td>
                                                <td className="px-4 py-3 text-center">
                                                    <div className="inline-flex items-center gap-1 whitespace-nowrap">
                                                        {canManageSponsorships && (sp.status === 'active' || sp.status === 'suspended') && (
                                                            <button
                                                                type="button"
                                                                onClick={() => router.post(route('finance.sponsors.sponsorships.toggle-suspend', sp.id), {}, { preserveScroll: true })}
                                                                className={`inline-flex items-center gap-1 px-2 py-1 rounded border text-[11px] font-bold ${
                                                                    sp.status === 'suspended'
                                                                        ? 'bg-emerald-50 hover:bg-emerald-600 text-emerald-700 hover:text-white border-emerald-200'
                                                                        : 'bg-amber-50 hover:bg-amber-600 text-amber-700 hover:text-white border-amber-200'
                                                                }`}
                                                            >
                                                                {sp.status === 'suspended' ? <><PlayCircle size={11} /> استئناف</> : <><PauseCircle size={11} /> تعليق</>}
                                                            </button>
                                                        )}
                                                        {canManageSponsorships && sp.status === 'active' && Number(sp.paid_amount || 0) <= 0 && (
                                                            <button type="button" onClick={() => { cancelForm.clearErrors(); cancelForm.reset(); setCancelTarget(sp); }} className="inline-flex items-center gap-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-[11px] font-bold">
                                                                <Ban size={11} /> إلغاء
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
                    </div>
                )}

                {/* TAB 3: SUMMARY STATEMENT */}
                {tab === 'summary' && (
                    <div className="space-y-4">
                        <div className={`${cardCls} p-4 flex flex-wrap items-center justify-between gap-3`}>
                            <div className="text-xs font-bold text-slate-700 dark:text-slate-200">
                                نسبة التحصيل الإجمالية: <span className="text-emerald-700 dark:text-emerald-400 tabular-nums">{summaryTotals.collection_rate || 0}%</span>
                            </div>
                            <div className="flex items-center gap-2">
                                <a href={route('finance.sponsors.summary.pdf', { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold">
                                    <Printer size={13} /> PDF مختصر
                                </a>
                                <a href={route('finance.sponsors.summary.csv', { branch_id: filters.branch_id, academic_year_id: filters.academic_year_id })} className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold">
                                    <Download size={13} /> CSV
                                </a>
                            </div>
                        </div>

                        <div className={`${cardCls} overflow-hidden`}>
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 text-xs font-bold text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-3">الجهة المانحة</th>
                                            <th className="px-4 py-3">النوع</th>
                                            <th className="px-4 py-3">الطلاب</th>
                                            <th className="px-4 py-3">إجمالي الكفالات</th>
                                            <th className="px-4 py-3">المدفوع</th>
                                            <th className="px-4 py-3">المتبقي</th>
                                            <th className="px-4 py-3">نسبة التحصيل</th>
                                            <th className="px-4 py-3 text-center">التفصيلي</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {summaryRows.map((row) => (
                                            <tr key={row.sponsor_id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                <td className="px-4 py-3 font-bold text-slate-900 dark:text-white">{row.name}</td>
                                                <td className="px-4 py-3 text-xs">{SPONSOR_TYPES[row.sponsor_type] || row.sponsor_type}</td>
                                                <td className="px-4 py-3 font-bold tabular-nums">{row.students_count}</td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs">{fmt(row.total_sponsored, symbol)}</td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs text-emerald-700">{fmt(row.total_paid, symbol)}</td>
                                                <td className="px-4 py-3 font-bold tabular-nums text-xs text-rose-600">{fmt(row.total_remaining, symbol)}</td>
                                                <td className="px-4 py-3 w-40">
                                                    <div className="flex items-center gap-2">
                                                        <div className="flex-1 h-2 bg-slate-200 dark:bg-slate-700 rounded overflow-hidden">
                                                            <div className="h-full bg-emerald-600" style={{ width: `${row.collection_rate}%` }} />
                                                        </div>
                                                        <span className="text-[11px] font-bold tabular-nums">{row.collection_rate}%</span>
                                                    </div>
                                                </td>
                                                <td className="px-4 py-3 text-center">
                                                    <button type="button" onClick={() => { setTab('detailed'); applyFilters({ tab: 'detailed', sponsor_id: row.sponsor_id }); }} className="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-xs font-bold">
                                                        <Eye size={12} /> عرض
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                {/* TAB 4: DETAILED STATEMENT */}
                {tab === 'detailed' && (
                    <div className="space-y-4">
                        <div className={`${cardCls} p-4 flex flex-wrap items-end justify-between gap-3`}>
                            <div className="flex flex-wrap items-end gap-2.5">
                                <div>
                                    <label className={labelCls}>اختر الجهة المانحة</label>
                                    <FinanceSelect value={filters.sponsor_id || ''} onChange={(e) => applyFilters({ tab: 'detailed', sponsor_id: e.target.value })} className={`${inputCls} text-xs w-64`}>
                                        {sponsors.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                    </FinanceSelect>
                                </div>
                                <div>
                                    <label className={labelCls}>من تاريخ</label>
                                    <FinanceDateInput type="date" value={filters.from_date || ''} onChange={(e) => applyFilters({ tab: 'detailed', from_date: e.target.value })} className={`${inputCls} text-xs`} />
                                </div>
                                <div>
                                    <label className={labelCls}>إلى تاريخ</label>
                                    <FinanceDateInput type="date" value={filters.to_date || ''} onChange={(e) => applyFilters({ tab: 'detailed', to_date: e.target.value })} className={`${inputCls} text-xs`} />
                                </div>
                            </div>

                            {detailedStatement?.sponsor && (
                                <div className="flex items-center gap-2">
                                    <a href={route('finance.sponsors.detailed.pdf', { sponsor: detailedStatement.sponsor.id, academic_year_id: filters.academic_year_id, from_date: filters.from_date || undefined, to_date: filters.to_date || undefined })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold">
                                        <Printer size={13} /> PDF تفصيلي
                                    </a>
                                    <a href={route('finance.sponsors.detailed.csv', { sponsor: detailedStatement.sponsor.id, academic_year_id: filters.academic_year_id, from_date: filters.from_date || undefined, to_date: filters.to_date || undefined })} className="inline-flex items-center gap-1.5 px-3 py-2 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold">
                                        <Download size={13} /> CSV
                                    </a>
                                </div>
                            )}
                        </div>

                        {!detailedStatement ? (
                            <div className={`${cardCls} p-12 text-center text-slate-400`}>اختر جهة مانحة لعرض كشف الحساب التفصيلي</div>
                        ) : (
                            <>
                                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                                    <div className={`${cardCls} p-3.5 text-center`}><p className="text-[11px] font-bold text-slate-500">الرصيد الافتتاحي</p><p className="text-sm font-bold mt-1 tabular-nums">{fmt(detailedStatement.summary.opening_balance, symbol)}</p></div>
                                    <div className={`${cardCls} p-3.5 text-center`}><p className="text-[11px] font-bold text-slate-500">إجمالي المدين (كفالات)</p><p className="text-sm font-bold text-indigo-700 mt-1 tabular-nums">{fmt(detailedStatement.summary.total_debit, symbol)}</p></div>
                                    <div className={`${cardCls} p-3.5 text-center`}><p className="text-[11px] font-bold text-slate-500">إجمالي الدائن (دفعات)</p><p className="text-sm font-bold text-emerald-700 mt-1 tabular-nums">{fmt(detailedStatement.summary.total_credit, symbol)}</p></div>
                                    <div className={`${cardCls} p-3.5 text-center`}><p className="text-[11px] font-bold text-slate-500">الرصيد المتبقي المستحق</p><p className="text-sm font-bold text-rose-600 mt-1 tabular-nums">{fmt(detailedStatement.summary.closing_balance, symbol)}</p></div>
                                </div>

                                <div className={`${cardCls} overflow-hidden`}>
                                    <div className="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">حركات الحساب التفصيلية (دفتر الأستاذ)</div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-xs text-right">
                                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80">
                                                <tr>
                                                    <th className="px-4 py-2.5">التاريخ</th>
                                                    <th className="px-4 py-2.5">البيان</th>
                                                    <th className="px-4 py-2.5">الطالب</th>
                                                    <th className="px-4 py-2.5">مدين</th>
                                                    <th className="px-4 py-2.5">دائن</th>
                                                    <th className="px-4 py-2.5">الرصيد التراكمي</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {!detailedStatement.entries?.length ? (
                                                    <tr><td colSpan={6} className="text-center py-8 text-slate-400">لا توجد حركات مالية</td></tr>
                                                ) : (
                                                    detailedStatement.entries.map((e) => (
                                                        <tr key={e.id}>
                                                            <td className="px-4 py-2 font-mono text-slate-500">{String(e.entry_date || '').slice(0, 10)}</td>
                                                            <td className="px-4 py-2 font-semibold">{e.description}</td>
                                                            <td className="px-4 py-2">{e.student?.user?.name || '—'}</td>
                                                            <td className="px-4 py-2 font-bold tabular-nums text-indigo-700">{fmt(e.debit, symbol)}</td>
                                                            <td className="px-4 py-2 font-bold tabular-nums text-emerald-700">{fmt(e.credit, symbol)}</td>
                                                            <td className="px-4 py-2 font-bold tabular-nums">{fmt(e.running_balance, symbol)}</td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <div className={`${cardCls} overflow-hidden`}>
                                    <div className="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/70 border-b border-slate-200 dark:border-slate-700/80 font-bold text-xs">سندات القبض الصادرة للجهة المانحة</div>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-xs text-right">
                                            <thead className="bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-200 dark:border-slate-700/80">
                                                <tr>
                                                    <th className="px-4 py-2.5">رقم السند</th>
                                                    <th className="px-4 py-2.5">التاريخ</th>
                                                    <th className="px-4 py-2.5">المبلغ</th>
                                                    <th className="px-4 py-2.5">الطريقة / البنك</th>
                                                    <th className="px-4 py-2.5">الحالة</th>
                                                    <th className="px-4 py-2.5 text-center">إجراءات</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                                {!detailedStatement.payments?.length ? (
                                                    <tr><td colSpan={6} className="text-center py-8 text-slate-400">لا توجد دفعات مسجلة</td></tr>
                                                ) : (
                                                    detailedStatement.payments.map((p) => (
                                                        <tr key={p.id}>
                                                            <td className="px-4 py-2 font-mono font-bold">{p.receipt_number}</td>
                                                            <td className="px-4 py-2 font-mono text-slate-500">{String(p.payment_date || '').slice(0, 10)}</td>
                                                            <td className="px-4 py-2 font-bold tabular-nums text-emerald-700">{fmt(p.amount, symbol)}</td>
                                                            <td className="px-4 py-2">{p.payment_method} {p.bank_name ? `— ${p.bank_name}` : ''}</td>
                                                            <td className="px-4 py-2">{p.status === 'voided' ? 'ملغى' : 'مرحّل'}</td>
                                                            <td className="px-4 py-2 text-center">
                                                                <div className="inline-flex gap-1">
                                                                    <a href={route('finance.sponsors.payments.pdf', p.id)} target="_blank" rel="noreferrer" className="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 border border-slate-200 font-bold"><Receipt size={11} className="inline" /> PDF</a>
                                                                    {canManagePayments && p.status !== 'voided' && (
                                                                        <button type="button" onClick={() => { voidForm.clearErrors(); voidForm.reset(); setVoidTarget(p); }} className="px-2 py-1 rounded bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 font-bold">إلغاء</button>
                                                                    )}
                                                                </div>
                                                            </td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </>
                        )}
                    </div>
                )}
            </div>

            {/* Sponsor Create/Edit Modal */}
            {sponsorModal && (
                <ModalShell title={sponsorModal === 'create' ? 'تسجيل جهة مانحة جديدة' : `تعديل: ${sponsorModal.name}`} onClose={() => setSponsorModal(null)}>
                    <form onSubmit={submitSponsor} className="space-y-3">
                        <div className="grid grid-cols-2 gap-3">
                            <div className="col-span-2 sm:col-span-1"><label className={labelCls}>اسم الجهة المانحة *</label><input required value={sponsorForm.data.name} onChange={(e) => sponsorForm.setData('name', e.target.value)} className={inputCls} /><FieldError message={sponsorForm.errors.name} /></div>
                            <div className="col-span-2 sm:col-span-1"><label className={labelCls}>نوع الجهة *</label><FinanceSelect value={sponsorForm.data.sponsor_type} onChange={(e) => sponsorForm.setData('sponsor_type', e.target.value)} className={inputCls}>{Object.entries(SPONSOR_TYPES).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</FinanceSelect></div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>الكود (اختياري)</label><input value={sponsorForm.data.code} onChange={(e) => sponsorForm.setData('code', e.target.value)} className={`${inputCls} font-mono`} /></div>
                            <div><label className={labelCls}>السقف السنوي (اختياري)</label><input type="number" step="0.01" min="0" value={sponsorForm.data.annual_budget_cap} onChange={(e) => sponsorForm.setData('annual_budget_cap', e.target.value)} className={`${inputCls} tabular-nums`} /></div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>اسم المسؤول / المندوب</label><input value={sponsorForm.data.contact_person} onChange={(e) => sponsorForm.setData('contact_person', e.target.value)} className={inputCls} /></div>
                            <div><label className={labelCls}>الهاتف</label><input value={sponsorForm.data.phone} onChange={(e) => sponsorForm.setData('phone', e.target.value)} className={`${inputCls} font-mono`} /></div>
                        </div>
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>البريد الإلكتروني</label><input type="email" value={sponsorForm.data.email} onChange={(e) => sponsorForm.setData('email', e.target.value)} className={inputCls} /></div>
                            <div><label className={labelCls}>العنوان</label><input value={sponsorForm.data.address} onChange={(e) => sponsorForm.setData('address', e.target.value)} className={inputCls} /></div>
                        </div>
                        <div><label className={labelCls}>ملاحظات</label><textarea rows={2} value={sponsorForm.data.notes} onChange={(e) => sponsorForm.setData('notes', e.target.value)} className={inputCls} /></div>
                        <button type="submit" disabled={sponsorForm.processing} className="w-full py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm disabled:opacity-50">
                            {sponsorForm.processing && <RefreshCw size={14} className="inline animate-spin ml-1" />} حفظ البيانات
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Assign Student Modal */}
            {assignModal && (
                <ModalShell title="ربط طالب بجهة مانحة (كفالة/منحة)" size="lg" onClose={() => setAssignModal(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); assignForm.post(route('finance.sponsors.assign-student'), { preserveScroll: true, onSuccess: () => setAssignModal(false) }); }} className="space-y-3.5">
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>الجهة المانحة *</label>
                                <FinanceSelect required value={assignForm.data.sponsor_id} onChange={(e) => assignForm.setData('sponsor_id', e.target.value)} className={inputCls}>
                                    <option value="">اختر الجهة...</option>
                                    {sponsors.filter((s) => s.is_active).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </FinanceSelect>
                                <FieldError message={assignForm.errors.sponsor_id} />
                            </div>
                            <div>
                                <label className={labelCls}>السنة الدراسية *</label>
                                <FinanceSelect required value={assignForm.data.academic_year_id} onChange={(e) => assignForm.setData('academic_year_id', e.target.value)} className={inputCls}>
                                    <option value="">اختر السنة...</option>
                                    {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                                </FinanceSelect>
                            </div>
                        </div>
                        <div>
                            <label className={labelCls}>بحث واختيار الطالب *</label>
                            <input placeholder="اكتب اسم الطالب للتصفية..." value={studentSearch} onChange={(e) => setStudentSearch(e.target.value)} className={`${inputCls} mb-1.5 text-xs`} />
                            <FinanceSelect required value={assignForm.data.student_id} onChange={(e) => assignForm.setData({ ...assignForm.data, student_id: e.target.value, invoice_id: '' })} className={inputCls}>
                                <option value="">اختر الطالب...</option>
                                {filteredStudents.map((s) => <option key={s.id} value={s.id}>{s.name} {s.username ? `(${s.username})` : ''}</option>)}
                            </FinanceSelect>
                            <FieldError message={assignForm.errors.student_id} />
                            {selectedStudent && selectedStudent.active_sponsorships_count > 0 && (
                                <div className="mt-2 p-2.5 rounded-md bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-xs flex items-center gap-2 font-semibold">
                                    <AlertTriangle size={14} className="shrink-0" />
                                    <span>
                                        تنبيه: لدى هذا الطالب {selectedStudent.active_sponsorships_count} كفالة/كفالات سابقة غير ملغاة بإجمالي{' '}
                                        <span className="tabular-nums font-bold">{fmt(selectedStudent.active_sponsored_total, symbol)}</span>.
                                    </span>
                                </div>
                            )}
                        </div>
                        <div>
                            <label className={labelCls}>الفاتورة (اختياري — افتراضياً الأحدث)</label>
                            <FinanceSelect value={assignForm.data.invoice_id} onChange={(e) => assignForm.setData('invoice_id', e.target.value)} className={inputCls}>
                                <option value="">تلقائي (أحدث فاتورة نشطة)</option>
                                {availableInvoices.map((inv) => <option key={inv.id} value={inv.id}>{inv.invoice_number} — المتبقي: {fmt(inv.remaining_balance, symbol)}</option>)}
                            </FinanceSelect>
                        </div>
                        {feeTypes.length > 0 && (
                            <div>
                                <label className={labelCls}>بنود الرسوم المشمولة (اختياري — اتركها فارغة لتشمل كامل الفاتورة)</label>
                                <div className="grid grid-cols-2 sm:grid-cols-3 gap-2 p-2.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 max-h-32 overflow-y-auto">
                                    {feeTypes.map((ft) => {
                                        const checked = (assignForm.data.applicable_fee_type_ids || []).includes(Number(ft.id));
                                        return (
                                            <label key={ft.id} className="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                                                <input type="checkbox" checked={checked} onChange={() => toggleFeeTypeInForm(assignForm, ft.id)} className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/20" />
                                                <span className="truncate">{ft.name}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>
                        )}
                        <div className="grid grid-cols-3 gap-3">
                            <div>
                                <label className={labelCls}>نوع التغطية</label>
                                <FinanceSelect value={assignForm.data.coverage_type} onChange={(e) => assignForm.setData('coverage_type', e.target.value)} className={inputCls}>
                                    <option value="percentage">نسبة %</option>
                                    <option value="fixed">مبلغ ثابت</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className={labelCls}>القيمة *</label>
                                <input required type="number" step="0.01" min="0.01" value={assignForm.data.coverage_value} onChange={(e) => assignForm.setData('coverage_value', e.target.value)} className={`${inputCls} tabular-nums`} />
                            </div>
                            <div>
                                <label className={labelCls}>تاريخ البدء</label>
                                <FinanceDateInput type="date" value={assignForm.data.start_date} onChange={(e) => assignForm.setData('start_date', e.target.value)} className={inputCls} />
                            </div>
                        </div>
                        {selectedInvoice && (
                            <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 text-xs space-y-1.5">
                                <div className="flex flex-wrap justify-between gap-2">
                                    <span>المتبقي على الفاتورة: <strong className="tabular-nums">{fmt(selectedInvoice.remaining_balance, symbol)}</strong></span>
                                    {assignForm.data.applicable_fee_type_ids?.length > 0 && (
                                        <span>إجمالي البنود المختارة: <strong className="tabular-nums">{fmt(previewCoverage.base, symbol)}</strong></span>
                                    )}
                                    <span>المبلغ المتوقع للكفالة: <strong className="text-emerald-700 tabular-nums">{fmt(previewSponsoredAmount, symbol)}</strong></span>
                                </div>
                                {!previewCoverage.hasFeeMatch && (
                                    <div className="text-rose-600 font-semibold">لا توجد بنود رسوم مطابقة للبنود المختارة في هذه الفاتورة.</div>
                                )}
                                {assignForm.data.sponsor_id && sponsorStatsMap[Number(assignForm.data.sponsor_id)]?.annual_budget_cap && (
                                    <div className="text-[11px] text-slate-500 pt-1 border-t border-slate-200 dark:border-slate-700 flex justify-between">
                                        <span>المتاح من السقف السنوي للجهة:</span>
                                        <strong className="tabular-nums text-slate-700 dark:text-slate-200">
                                            {fmt(sponsorStatsMap[Number(assignForm.data.sponsor_id)].budget_remaining, symbol)}
                                        </strong>
                                    </div>
                                )}
                            </div>
                        )}
                        <div><label className={labelCls}>ملاحظات</label><textarea rows={2} value={assignForm.data.notes} onChange={(e) => assignForm.setData('notes', e.target.value)} className={inputCls} /></div>
                        <button type="submit" disabled={assignForm.processing} className="w-full py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm disabled:opacity-50">تأكيد ربط الطالب بالجهة المانحة</button>
                    </form>
                </ModalShell>
            )}

            {/* Bulk Assign Students Modal */}
            {bulkAssignModal && (
                <ModalShell title="ربط جماعي للطلاب بجهة مانحة" subtitle="اختر عدة طلاب لربطهم دفعة واحدة بنفس شروط التغطية" size="lg" onClose={() => setBulkAssignModal(false)}>
                    <form onSubmit={(e) => { e.preventDefault(); bulkAssignForm.post(route('finance.sponsors.bulk-assign'), { preserveScroll: true, onSuccess: () => setBulkAssignModal(false) }); }} className="space-y-3.5">
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>الجهة المانحة *</label>
                                <FinanceSelect required value={bulkAssignForm.data.sponsor_id} onChange={(e) => bulkAssignForm.setData('sponsor_id', e.target.value)} className={inputCls}>
                                    <option value="">اختر الجهة...</option>
                                    {sponsors.filter((s) => s.is_active).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                                </FinanceSelect>
                                <FieldError message={bulkAssignForm.errors.sponsor_id} />
                            </div>
                            <div>
                                <label className={labelCls}>السنة الدراسية *</label>
                                <FinanceSelect required value={bulkAssignForm.data.academic_year_id} onChange={(e) => bulkAssignForm.setData('academic_year_id', e.target.value)} className={inputCls}>
                                    <option value="">اختر السنة...</option>
                                    {academicYears.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
                                </FinanceSelect>
                            </div>
                        </div>
                        <div className="grid grid-cols-3 gap-3">
                            <div>
                                <label className={labelCls}>نوع التغطية</label>
                                <FinanceSelect value={bulkAssignForm.data.coverage_type} onChange={(e) => bulkAssignForm.setData('coverage_type', e.target.value)} className={inputCls}>
                                    <option value="percentage">نسبة %</option>
                                    <option value="fixed">مبلغ ثابت</option>
                                </FinanceSelect>
                            </div>
                            <div>
                                <label className={labelCls}>القيمة *</label>
                                <input required type="number" step="0.01" min="0.01" value={bulkAssignForm.data.coverage_value} onChange={(e) => bulkAssignForm.setData('coverage_value', e.target.value)} className={`${inputCls} tabular-nums`} />
                            </div>
                            <div>
                                <label className={labelCls}>تاريخ البدء</label>
                                <FinanceDateInput type="date" value={bulkAssignForm.data.start_date} onChange={(e) => bulkAssignForm.setData('start_date', e.target.value)} className={inputCls} />
                            </div>
                        </div>
                        {feeTypes.length > 0 && (
                            <div>
                                <label className={labelCls}>بنود الرسوم المشمولة (اختياري)</label>
                                <div className="grid grid-cols-2 sm:grid-cols-3 gap-2 p-2.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 max-h-28 overflow-y-auto">
                                    {feeTypes.map((ft) => {
                                        const checked = (bulkAssignForm.data.applicable_fee_type_ids || []).includes(Number(ft.id));
                                        return (
                                            <label key={ft.id} className="inline-flex items-center gap-1.5 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
                                                <input type="checkbox" checked={checked} onChange={() => toggleFeeTypeInForm(bulkAssignForm, ft.id)} className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/20" />
                                                <span className="truncate">{ft.name}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>
                        )}
                        <div>
                            <div className="flex items-center justify-between gap-2 mb-1.5">
                                <label className="text-[11px] font-bold text-slate-600 dark:text-slate-400">
                                    تحديد الطلاب ({bulkAssignForm.data.student_ids.length} محدد)
                                </label>
                                <div className="flex items-center gap-1.5">
                                    <button type="button" onClick={selectAllVisibleBulkStudents} className="px-2 py-0.5 rounded border border-indigo-200 bg-indigo-50 text-indigo-700 text-[10px] font-bold">تحديد الكل (ذوي الفواتير)</button>
                                    <button type="button" onClick={() => bulkAssignForm.setData('student_ids', [])} className="px-2 py-0.5 rounded border border-slate-200 bg-slate-100 text-slate-600 text-[10px] font-bold">إلغاء التحديد</button>
                                </div>
                            </div>
                            <input placeholder="بحث باسم الطالب أو اسم المستخدم..." value={bulkStudentSearch} onChange={(e) => setBulkStudentSearch(e.target.value)} className={`${inputCls} mb-1.5 text-xs`} />
                            <div className="border border-slate-200 dark:border-slate-700 rounded-md max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                {bulkFilteredStudents.length === 0 ? (
                                    <div className="p-4 text-center text-xs text-slate-400">لا توجد نتائج مطابقة</div>
                                ) : (
                                    bulkFilteredStudents.map((s) => {
                                        const checked = bulkAssignForm.data.student_ids.includes(Number(s.id));
                                        return (
                                            <label key={s.id} className={`flex items-center justify-between gap-2 px-3 py-2 text-xs cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50 ${!s.latestInvoice ? 'opacity-60' : ''}`}>
                                                <span className="flex items-center gap-2 min-w-0">
                                                    <input type="checkbox" checked={checked} onChange={() => toggleBulkStudent(s.id)} className="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500/20" />
                                                    <span className="font-semibold truncate">{s.name}</span>
                                                    {s.active_sponsorships_count > 0 && (
                                                        <span className="px-1.5 py-0.5 rounded border border-amber-200 bg-amber-50 text-amber-700 text-[10px] font-bold shrink-0">لديه {s.active_sponsorships_count} كفالة</span>
                                                    )}
                                                </span>
                                                <span className="tabular-nums text-[11px] text-slate-500 shrink-0">
                                                    {s.latestInvoice ? `متبقي: ${fmt(s.latestInvoice.remaining_balance, symbol)}` : 'لا توجد فاتورة'}
                                                </span>
                                            </label>
                                        );
                                    })
                                )}
                            </div>
                            <FieldError message={bulkAssignForm.errors.student_ids} />
                        </div>
                        {bulkAssignForm.data.student_ids.length > 0 && (() => {
                            const spStats = bulkAssignForm.data.sponsor_id ? sponsorStatsMap[Number(bulkAssignForm.data.sponsor_id)] : null;
                            const remBudget = spStats?.annual_budget_cap ? Number(spStats.budget_remaining || 0) : null;
                            const exceedsBudget = remBudget !== null && bulkEstimate.total > remBudget + 0.01;
                            return (
                                <div className={`p-3 rounded-md border text-xs space-y-1 ${exceedsBudget ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700'}`}>
                                    <div className="flex flex-wrap justify-between gap-2">
                                        <span>الطلاب المؤهلون: <strong className="tabular-nums">{bulkEstimate.eligibleCount}</strong></span>
                                        {bulkEstimate.noInvoiceCount > 0 && (
                                            <span className="text-amber-700">بدون فاتورة (سيتم تخطيهم): <strong className="tabular-nums">{bulkEstimate.noInvoiceCount}</strong></span>
                                        )}
                                        <span>إجمالي الكفالات المتوقع: <strong className="tabular-nums">{fmt(bulkEstimate.total, symbol)}</strong></span>
                                    </div>
                                    {remBudget !== null && (
                                        <div className="flex justify-between pt-1 border-t border-slate-200/80 dark:border-slate-700">
                                            <span>المتاح من السقف السنوي للجهة:</span>
                                            <strong className="tabular-nums">{fmt(remBudget, symbol)}</strong>
                                        </div>
                                    )}
                                    {exceedsBudget && (
                                        <div className="font-bold flex items-center gap-1 pt-1">
                                            <AlertTriangle size={13} /> الإجمالي المتوقع يتجاوز السقف السنوي المتاح للجهة المانحة.
                                        </div>
                                    )}
                                </div>
                            );
                        })()}
                        <div><label className={labelCls}>ملاحظات</label><textarea rows={2} value={bulkAssignForm.data.notes} onChange={(e) => bulkAssignForm.setData('notes', e.target.value)} className={inputCls} /></div>
                        <button type="submit" disabled={bulkAssignForm.processing || bulkAssignForm.data.student_ids.length === 0} className="w-full py-2.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-sm disabled:opacity-50">
                            تنفيذ الربط الجماعي ({bulkAssignForm.data.student_ids.length})
                        </button>
                    </form>
                </ModalShell>
            )}

            {/* Sponsor Payment Modal */}
            {paymentSponsor && (
                <ModalShell title="تسجيل دفعة من الجهة المانحة" subtitle={paymentSponsor.name} onClose={() => setPaymentSponsor(null)}>
                    <form onSubmit={submitPayment} className="space-y-3">
                        <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span>
                                الرصيد المستحق على الجهة:{' '}
                                <strong className="text-rose-600 dark:text-rose-400 tabular-nums">{fmt(Math.max(0, paymentSponsorRemaining), symbol)}</strong>
                            </span>
                            {quickFillAmount > 0 && (
                                <button
                                    type="button"
                                    onClick={() => payForm.setData('amount', quickFillAmount.toFixed(2))}
                                    className="px-2.5 py-1 rounded border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-[11px] font-bold"
                                >
                                    تعبئة الرصيد المستحق ({fmt(quickFillAmount, symbol)})
                                </button>
                            )}
                        </div>
                        {paymentSponsorSponsorships.length > 0 && (
                            <div>
                                <label className={labelCls}>توجيه الدفعة (اختياري)</label>
                                <FinanceSelect value={payForm.data.sponsorship_id} onChange={(e) => payForm.setData('sponsorship_id', e.target.value)} className={`${inputCls} text-xs`}>
                                    <option value="">توزيع تلقائي (FIFO) على جميع منح الجهة</option>
                                    {paymentSponsorSponsorships.map((sp) => (
                                        <option key={sp.id} value={sp.id}>
                                            {sp.student_name} — {sp.invoice_number} (متبقي: {fmt(sp.remaining_amount, symbol)})
                                        </option>
                                    ))}
                                </FinanceSelect>
                            </div>
                        )}
                        <div className="grid grid-cols-2 gap-3">
                            <div><label className={labelCls}>المبلغ *</label><input required type="number" step="0.01" min="0.01" value={payForm.data.amount} onChange={(e) => payForm.setData('amount', e.target.value)} className={`${inputCls} tabular-nums`} /><FieldError message={payForm.errors.amount} /></div>
                            <div><label className={labelCls}>تاريخ الدفعة *</label><FinanceDateInput required type="date" value={payForm.data.payment_date} onChange={(e) => payForm.setData('payment_date', e.target.value)} className={inputCls} /></div>
                        </div>
                        {isAdvancePayment && (
                            <div className="p-2.5 rounded-md bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-xs flex items-center gap-2 font-semibold">
                                <AlertTriangle size={14} className="shrink-0" />
                                <span>المبلغ يتجاوز الرصيد المستحق — سيتم تسجيل الفائض ({fmt(Number(payForm.data.amount) - Math.max(0, paymentSponsorRemaining), symbol)}) كدفعة مقدمة غير موزعة (unallocated_advance).</span>
                            </div>
                        )}
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className={labelCls}>طريقة الدفع</label>
                                <FinanceSelect value={payForm.data.payment_method} onChange={(e) => payForm.setData('payment_method', e.target.value)} className={inputCls}>
                                    <option value="bank_transfer">تحويل بنكي</option>
                                    <option value="cash">نقدي</option>
                                    <option value="cheque">شيك</option>
                                    <option value="pos_card">بطاقة / POS</option>
                                </FinanceSelect>
                            </div>
                            <div><label className={labelCls}>رقم المرجع</label><input value={payForm.data.reference_no} onChange={(e) => payForm.setData('reference_no', e.target.value)} className={`${inputCls} font-mono`} /></div>
                        </div>
                        {(payForm.data.payment_method === 'bank_transfer' || payForm.data.payment_method === 'cheque') && (
                            <div className="space-y-1.5">
                                <label className={labelCls}>اسم البنك</label>
                                {activeBanks.length > 0 ? (
                                    <>
                                        <FinanceSelect value={manualBank ? '__custom__' : payForm.data.bank_name} onChange={(e) => { if (e.target.value === '__custom__') { setManualBank(true); payForm.setData('bank_name', ''); } else { setManualBank(false); payForm.setData('bank_name', e.target.value); } }} className={inputCls}>
                                            <option value="">اختر البنك...</option>
                                            {activeBanks.map((b, i) => <option key={i} value={b.bank_name}>{b.bank_name}{b.account_number ? ` — ${b.account_number}` : ''}</option>)}
                                            <option value="__custom__">بنك آخر (إدخال يدوي)</option>
                                        </FinanceSelect>
                                        {manualBank && <input placeholder="اسم البنك يدوياً" value={payForm.data.bank_name} onChange={(e) => payForm.setData('bank_name', e.target.value)} className={inputCls} />}
                                    </>
                                ) : (
                                    <input placeholder="اسم البنك" value={payForm.data.bank_name} onChange={(e) => payForm.setData('bank_name', e.target.value)} className={inputCls} />
                                )}
                            </div>
                        )}
                        <div><label className={labelCls}>ملاحظات</label><textarea rows={2} value={payForm.data.notes} onChange={(e) => payForm.setData('notes', e.target.value)} className={inputCls} /></div>
                        <button type="submit" disabled={payForm.processing} className="w-full py-2.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm disabled:opacity-50">حفظ وإصدار سند قبض الجهة المانحة</button>
                    </form>
                </ModalShell>
            )}

            {/* Cancel Sponsorship Modal */}
            {cancelTarget && (
                <ModalShell title="إلغاء كفالة طالب" subtitle={cancelTarget.student?.user?.name} onClose={() => setCancelTarget(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); cancelForm.post(route('finance.sponsors.sponsorships.cancel', cancelTarget.id), { preserveScroll: true, onSuccess: () => setCancelTarget(null) }); }} className="space-y-3">
                        <label className={labelCls}>سبب الإلغاء الإلزامي *</label>
                        <textarea required rows={3} value={cancelForm.data.cancel_reason} onChange={(e) => cancelForm.setData('cancel_reason', e.target.value)} className={inputCls} />
                        <button type="submit" disabled={cancelForm.processing} className="w-full py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm">تأكيد الإلغاء</button>
                    </form>
                </ModalShell>
            )}

            {/* Void Sponsor Payment Modal */}
            {voidTarget && (
                <ModalShell title="إلغاء سند قبض جهة مانحة" subtitle={voidTarget.receipt_number} onClose={() => setVoidTarget(null)}>
                    <form onSubmit={(e) => { e.preventDefault(); voidForm.post(route('finance.sponsors.payments.void', voidTarget.id), { preserveScroll: true, onSuccess: () => setVoidTarget(null) }); }} className="space-y-3">
                        <label className={labelCls}>سبب الإلغاء الإلزامي *</label>
                        <textarea required rows={3} value={voidForm.data.void_reason} onChange={(e) => voidForm.setData('void_reason', e.target.value)} className={inputCls} />
                        <button type="submit" disabled={voidForm.processing} className="w-full py-2.5 rounded-md bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm">تأكيد إلغاء السند</button>
                    </form>
                </ModalShell>
            )}
        </AdminLayout>
    );
}
