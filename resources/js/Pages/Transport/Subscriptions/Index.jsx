import React, { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { exportTransportExcel } from '@/Utils/transportExcel';
import QRCode from 'react-qr-code';
import toast from 'react-hot-toast';
import { UserPlus, Users, Plus, ArrowLeftRight, PauseCircle, RotateCcw, XCircle, QrCode, Pencil, X, Search, FileSpreadsheet, Loader2, AlertTriangle, ChevronDown, ChevronUp } from 'lucide-react';

export default function TransportSubscriptionsIndex({
    subscriptions = { data: [], links: [] },
    stats = {},
    currencySymbol = 'ريال',
    routes = [],
    students = [],
    pendingAssignmentStudents = [],
    sections = [],
    grades = [],
    divisions = [],
    academicYears = [],
    academicYearId,
    filters = {},
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [transferTarget, setTransferTarget] = useState(null);
    const [qrSub, setQrSub] = useState(null);
    const [reasonModal, setReasonModal] = useState(null); // { type: 'suspend'|'cancel', sub }
    const [exportingExcel, setExportingExcel] = useState(false);

    const handleExportRosterExcel = async () => {
        if (exportingExcel) return;
        setExportingExcel(true);
        const toastId = toast.loading('جاري تجهيز ملف Excel...');
        try {
            const filename = await exportTransportExcel('roster', {
                branch_id: branchId,
                route_id: filters.route_id || undefined,
            });
            toast.success(`تم تصدير ${filename}`, { id: toastId });
        } catch (err) {
            console.error('Transport Excel export failed:', err);
            toast.error('تعذر تصدير ملف Excel. يرجى المحاولة مرة أخرى.', { id: toastId });
        } finally {
            setExportingExcel(false);
        }
    };
    const [modalSectionId, setModalSectionId] = useState('');
    const [modalGradeId, setModalGradeId] = useState('');
    const [modalDivisionId, setModalDivisionId] = useState('');
    const [showPendingPanel, setShowPendingPanel] = useState(false);
    const [bulkModalOpen, setBulkModalOpen] = useState(false);
    const [bulkSectionId, setBulkSectionId] = useState('');
    const [bulkGradeId, setBulkGradeId] = useState('');
    const [bulkDivisionId, setBulkDivisionId] = useState('');
    const [bulkSearch, setBulkSearch] = useState('');
    const [bulkOnlyPending, setBulkOnlyPending] = useState(false);

    const bulkForm = useForm({
        student_ids: [],
        academic_year_id: academicYearId || '',
        route_id: '',
        pickup_stop_id: '',
        dropoff_stop_id: '',
        direction: 'round_trip',
        start_date: '',
        end_date: '',
        agreed_fee: '',
        auto_assign_seats: true,
        notes: '',
        branch_id: branchId || '',
    });

    const form = useForm({
        student_id: '',
        academic_year_id: academicYearId || '',
        route_id: '',
        pickup_stop_id: '',
        dropoff_stop_id: '',
        direction: 'round_trip',
        seat_number: '',
        start_date: '',
        end_date: '',
        agreed_fee: '',
        status: 'active',
        notes: '',
        branch_id: branchId || '',
    });

    const transferForm = useForm({
        route_id: '',
        pickup_stop_id: '',
        dropoff_stop_id: '',
        seat_number: '',
    });

    const reasonForm = useForm({ reason: '' });

    const selectedRoute = routes.find((r) => String(r.id) === String(form.data.route_id));
    const selectedTransferRoute = routes.find((r) => String(r.id) === String(transferForm.data.route_id));
    const rows = subscriptions.data || [];

    const getEnrollmentDivision = (sub) => sub?.enrollment?.division || sub?.student?.current_enrollment?.division || null;
    const getSubAcademicInfo = (sub) => {
        const division = getEnrollmentDivision(sub);
        const grade = division?.grade || null;
        const section = grade?.section || null;
        return {
            sectionName: section?.name || '—',
            gradeName: grade?.name || '—',
            divisionName: division?.name || '—',
        };
    };

    const filterGrades = filters.section_id
        ? grades.filter((g) => String(g.section_id) === String(filters.section_id))
        : grades;

    const filterDivisions = filters.grade_id
        ? divisions.filter((d) => String(d.grade_id) === String(filters.grade_id))
        : filters.section_id
            ? divisions.filter((d) => filterGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const modalGrades = modalSectionId
        ? grades.filter((g) => String(g.section_id) === String(modalSectionId))
        : grades;

    const modalDivisions = modalGradeId
        ? divisions.filter((d) => String(d.grade_id) === String(modalGradeId))
        : modalSectionId
            ? divisions.filter((d) => modalGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const filteredModalStudents = students.filter((s) => {
        if (modalDivisionId && String(s.division_id) !== String(modalDivisionId)) return false;
        if (modalGradeId && String(s.grade_id) !== String(modalGradeId)) return false;
        if (modalSectionId && String(s.section_id) !== String(modalSectionId)) return false;
        return true;
    });

    const selectedBulkRoute = routes.find((r) => String(r.id) === String(bulkForm.data.route_id));
    const bulkSuggestedFee = (() => {
        if (!selectedBulkRoute?.zone) return null;
        return bulkForm.data.direction === 'round_trip'
            ? Number(selectedBulkRoute.zone.round_trip_fee || 0)
            : Number(selectedBulkRoute.zone.one_way_fee || 0);
    })();
    const bulkRouteCapacity = selectedBulkRoute?.vehicle?.capacity ? Number(selectedBulkRoute.vehicle.capacity) : 0;
    const bulkRouteActiveCount = Number(selectedBulkRoute?.active_subscriptions_count || 0);
    const bulkAvailableSeats = bulkRouteCapacity > 0 ? Math.max(0, bulkRouteCapacity - bulkRouteActiveCount) : null;
    const bulkSelectedCount = bulkForm.data.student_ids.length;
    const bulkOverCapacity = bulkAvailableSeats !== null && bulkSelectedCount > bulkAvailableSeats;

    const bulkGrades = bulkSectionId
        ? grades.filter((g) => String(g.section_id) === String(bulkSectionId))
        : grades;
    const bulkDivisions = bulkGradeId
        ? divisions.filter((d) => String(d.grade_id) === String(bulkGradeId))
        : bulkSectionId
            ? divisions.filter((d) => bulkGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const bulkEligibleStudents = students.filter((s) => {
        if (s.has_active_subscription) return false;
        if (bulkOnlyPending && !s.wants_transport) return false;
        if (bulkDivisionId && String(s.division_id) !== String(bulkDivisionId)) return false;
        if (bulkGradeId && String(s.grade_id) !== String(bulkGradeId)) return false;
        if (bulkSectionId && String(s.section_id) !== String(bulkSectionId)) return false;
        if (bulkSearch.trim()) {
            const q = bulkSearch.trim().toLowerCase();
            if (!(s.name || '').toLowerCase().includes(q)) return false;
        }
        return true;
    });

    const openBulkModal = (onlyPending = false) => {
        setBulkSectionId('');
        setBulkGradeId('');
        setBulkDivisionId('');
        setBulkSearch('');
        setBulkOnlyPending(onlyPending);
        const initialIds = onlyPending ? pendingAssignmentStudents.map((s) => s.id) : [];
        bulkForm.setData({
            student_ids: initialIds,
            academic_year_id: academicYearId || '',
            route_id: '',
            pickup_stop_id: '',
            dropoff_stop_id: '',
            direction: 'round_trip',
            start_date: '',
            end_date: '',
            agreed_fee: '',
            auto_assign_seats: true,
            notes: '',
            branch_id: branchId || '',
        });
        bulkForm.clearErrors();
        setBulkModalOpen(true);
    };

    const toggleBulkStudent = (studentId) => {
        const current = bulkForm.data.student_ids;
        const exists = current.includes(studentId);
        bulkForm.setData(
            'student_ids',
            exists ? current.filter((id) => id !== studentId) : [...current, studentId]
        );
    };

    const selectAllVisibleBulk = () => {
        const visibleIds = bulkEligibleStudents.map((s) => s.id);
        const merged = Array.from(new Set([...bulkForm.data.student_ids, ...visibleIds]));
        bulkForm.setData('student_ids', merged);
    };

    const clearBulkSelection = () => {
        bulkForm.setData('student_ids', []);
    };

    const submitBulk = (e) => {
        e.preventDefault();
        if (bulkOverCapacity || bulkSelectedCount === 0) return;
        bulkForm.post(route('transport.subscriptions.bulk'), {
            onSuccess: () => setBulkModalOpen(false),
        });
    };

    const suggestedFee = (() => {
        if (!selectedRoute?.zone) return null;
        return form.data.direction === 'round_trip'
            ? Number(selectedRoute.zone.round_trip_fee || 0)
            : Number(selectedRoute.zone.one_way_fee || 0);
    })();

    const fmtMoney = (val) => `${Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currencySymbol}`;
    const directionLabel = (d) => ({ round_trip: 'ذهاب وعودة', pickup_only: 'ذهاب فقط', dropoff_only: 'عودة فقط' }[d] || d);
    const statusBadge = (s) => {
        const map = {
            active: ['نشط', 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800'],
            suspended: ['معلق', 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800'],
            cancelled: ['ملغي', 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800'],
        };
        const [label, cls] = map[s] || map.active;
        return <span className={`px-2 py-0.5 text-xs font-semibold rounded border ${cls}`}>{label}</span>;
    };

    const applyFilters = (patch) => {
        router.get(route('transport.subscriptions.index'), {
            branch_id: branchId,
            academic_year_id: academicYearId,
            route_id: filters.route_id || '',
            status: filters.status || '',
            section_id: filters.section_id || '',
            grade_id: filters.grade_id || '',
            division_id: filters.division_id || '',
            search,
            ...patch,
        }, { preserveState: true, replace: true });
    };

    const openCreate = () => {
        setEditing(null);
        setModalSectionId('');
        setModalGradeId('');
        setModalDivisionId('');
        form.setData({ student_id: '', academic_year_id: academicYearId || '', route_id: '', pickup_stop_id: '', dropoff_stop_id: '', direction: 'round_trip', seat_number: '', start_date: '', end_date: '', agreed_fee: '', status: 'active', notes: '', branch_id: branchId || '' });
        form.clearErrors();
        setModalOpen(true);
    };

    const openAssignPending = (student) => {
        setEditing(null);
        setModalSectionId(student.section_id ? String(student.section_id) : '');
        setModalGradeId(student.grade_id ? String(student.grade_id) : '');
        setModalDivisionId(student.division_id ? String(student.division_id) : '');
        form.setData({
            student_id: student.id,
            academic_year_id: academicYearId || '',
            route_id: '',
            pickup_stop_id: '',
            dropoff_stop_id: '',
            direction: 'round_trip',
            seat_number: '',
            start_date: '',
            end_date: '',
            agreed_fee: '',
            status: 'active',
            notes: '',
            branch_id: branchId || '',
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const openEdit = (sub) => {
        setEditing(sub);
        form.setData({
            student_id: sub.student_id,
            academic_year_id: sub.academic_year_id,
            route_id: sub.route_id,
            pickup_stop_id: sub.pickup_stop_id || '',
            dropoff_stop_id: sub.dropoff_stop_id || '',
            direction: sub.direction,
            seat_number: sub.seat_number || '',
            start_date: sub.start_date ? String(sub.start_date).slice(0, 10) : '',
            end_date: sub.end_date ? String(sub.end_date).slice(0, 10) : '',
            agreed_fee: sub.agreed_fee ?? '',
            status: sub.status,
            notes: sub.notes || '',
            branch_id: sub.branch_id,
        });
        form.clearErrors();
        setModalOpen(true);
    };

    const submit = (e) => {
        e.preventDefault();
        if (editing) {
            form.put(route('transport.subscriptions.update', editing.id), { onSuccess: () => setModalOpen(false) });
        } else {
            form.post(route('transport.subscriptions.store'), { onSuccess: () => setModalOpen(false) });
        }
    };

    const openTransfer = (sub) => {
        setTransferTarget(sub);
        transferForm.setData({ route_id: '', pickup_stop_id: '', dropoff_stop_id: '', seat_number: sub.seat_number || '' });
        transferForm.clearErrors();
    };

    const submitTransfer = (e) => {
        e.preventDefault();
        transferForm.post(route('transport.subscriptions.transfer', transferTarget.id), { onSuccess: () => setTransferTarget(null) });
    };

    const openReasonModal = (type, sub) => {
        reasonForm.setData({ reason: '' });
        reasonForm.clearErrors();
        setReasonModal({ type, sub });
    };

    const submitReasonModal = (e) => {
        e.preventDefault();
        const routeName = reasonModal.type === 'suspend' ? 'transport.subscriptions.suspend' : 'transport.subscriptions.cancel';
        reasonForm.post(route(routeName, reasonModal.sub.id), {
            onSuccess: () => setReasonModal(null),
        });
    };

    const reactivateSub = (sub) => {
        router.post(route('transport.subscriptions.reactivate', sub.id), {}, { preserveScroll: true });
    };

    return (
        <AdminLayout activeMenu="اشتراكات الطلاب">
            <Head title="اشتراكات النقل" />

            <div className="space-y-4">
                <div className="erp-page-header flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <UserPlus size={20} className="text-primary-600" />
                            اشتراكات النقل للطلاب
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">تسجيل وتوزيع الطلاب على المسارات والمحطات مع مزامنة تلقائية لحالة الاشتراك المالي</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {canSwitchBranches && branches.length > 0 && (
                            <TransportSelect
                                className="min-w-[170px]"
                                value={branchId || ''}
                                onChange={(val) => applyFilters({ branch_id: val })}
                                options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                placeholder="اختر الفرع..."
                            />
                        )}
                        <button
                            type="button"
                            onClick={handleExportRosterExcel}
                            disabled={exportingExcel}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md border border-emerald-700/30 bg-emerald-50/70 text-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800/60 hover:bg-emerald-100/80 dark:hover:bg-emerald-900/40 disabled:opacity-50"
                        >
                            {exportingExcel ? <Loader2 size={15} className="animate-spin" /> : <FileSpreadsheet size={15} />}
                            {exportingExcel ? 'جاري التصدير...' : 'Excel (.xlsx)'}
                        </button>
                        <a href={route('transport.reports.boarding-cards.pdf', { branch_id: branchId, route_id: filters.route_id || '' })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800">
                            <QrCode size={15} /> بطاقات QR
                        </a>
                        <button onClick={() => openBulkModal(false)} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md border border-primary-600 text-primary-700 dark:text-primary-300 hover:bg-primary-50 dark:hover:bg-primary-950/30 transition-colors">
                            <Users size={15} /> توزيع جماعي
                        </button>
                        <button onClick={openCreate} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">
                            <Plus size={15} /> اشتراك جديد
                        </button>
                    </div>
                </div>

                {/* KPIs */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">إجمالي الاشتراكات</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{stats.total ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">الاشتراكات النشطة</div>
                        <div className="text-2xl font-bold text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">{stats.active ?? 0}</div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">المعلقة / الملغاة</div>
                        <div className="text-2xl font-bold text-amber-600 mt-1 tabular-nums">
                            {stats.suspended ?? 0}
                            <span className="text-sm font-normal text-rose-500"> / {stats.cancelled ?? 0}</span>
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs text-slate-500">إجمالي الرسوم النشطة</div>
                        <div className="text-lg font-bold text-slate-900 dark:text-white mt-1.5 tabular-nums">{fmtMoney(stats.active_fees_total)}</div>
                    </div>
                </div>

                {/* Pending Bus Assignment Alert & Panel */}
                {pendingAssignmentStudents.length > 0 && (
                    <div className="bg-amber-50/70 dark:bg-amber-950/20 border border-amber-300 dark:border-amber-800 rounded-lg overflow-hidden">
                        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 px-4 py-3">
                            <div className="flex items-center gap-2 text-xs font-semibold text-amber-800 dark:text-amber-200">
                                <AlertTriangle size={16} className="shrink-0 text-amber-600 dark:text-amber-400" />
                                <span>
                                    يوجد (<span className="tabular-nums font-bold">{pendingAssignmentStudents.length}</span>) طالب مسجّل كمشترك في النقل من صفحة الطلاب وبانتظار التوزيع على باص.
                                </span>
                            </div>
                            <div className="flex flex-wrap items-center gap-2 shrink-0">
                                <button
                                    type="button"
                                    onClick={() => openBulkModal(true)}
                                    className="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white transition-colors"
                                >
                                    <Users size={14} /> توزيع جماعي للمنتظرين
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setShowPendingPanel((prev) => !prev)}
                                    className="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-amber-300 dark:border-amber-700 bg-white dark:bg-slate-900 text-amber-800 dark:text-amber-200 hover:bg-amber-100/60 dark:hover:bg-amber-900/30 transition-colors"
                                >
                                    {showPendingPanel ? (
                                        <>إخفاء القائمة <ChevronUp size={14} /></>
                                    ) : (
                                        <>عرض القائمة للتوزيع <ChevronDown size={14} /></>
                                    )}
                                </button>
                            </div>
                        </div>

                        {showPendingPanel && (
                            <div className="border-t border-amber-200 dark:border-amber-800/80 bg-white dark:bg-slate-900 overflow-x-auto">
                                <table className="w-full text-sm text-right">
                                    <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                        <tr>
                                            <th className="px-4 py-2 font-semibold">الطالب</th>
                                            <th className="px-4 py-2 font-semibold">المرحلة / الصف / الشعبة</th>
                                            <th className="px-4 py-2 font-semibold">الهاتف</th>
                                            <th className="px-4 py-2 font-semibold text-left">إجراء</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {pendingAssignmentStudents.map((s) => (
                                            <tr key={s.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                                <td className="px-4 py-2 font-semibold text-slate-900 dark:text-white">{s.name}</td>
                                                <td className="px-4 py-2 text-xs text-slate-600 dark:text-slate-400">{s.grade_label || '—'}</td>
                                                <td className="px-4 py-2 text-xs tabular-nums text-slate-500" dir="ltr">{s.phone || '—'}</td>
                                                <td className="px-4 py-2 text-left whitespace-nowrap">
                                                    <button
                                                        type="button"
                                                        onClick={() => openAssignPending(s)}
                                                        className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white transition-colors"
                                                    >
                                                        <Plus size={13} /> توزيع على باص
                                                    </button>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* Filters */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3 space-y-3">
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div className="relative">
                            <Search size={14} className="absolute right-3 top-2.5 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) => e.key === 'Enter' && applyFilters({ search })}
                                placeholder="بحث باسم الطالب..."
                                className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                            />
                        </div>
                        <TransportSelect
                            value={academicYearId || ''}
                            onChange={(val) => applyFilters({ academic_year_id: val, division_id: '' })}
                            options={academicYears.map((y) => ({ value: y.id, label: y.name }))}
                            placeholder="السنة الدراسية..."
                        />
                        <TransportSelect
                            value={filters.route_id || ''}
                            onChange={(val) => applyFilters({ route_id: val })}
                            options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: r.id, label: r.name }))]}
                            placeholder="جميع المسارات"
                        />
                        <TransportSelect
                            value={filters.status || ''}
                            onChange={(val) => applyFilters({ status: val })}
                            options={[
                                { value: '', label: 'جميع الحالات' },
                                { value: 'active', label: 'نشط' },
                                { value: 'suspended', label: 'معلق' },
                                { value: 'cancelled', label: 'ملغي' },
                            ]}
                            placeholder="جميع الحالات"
                        />
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <TransportSelect
                            value={filters.section_id || ''}
                            onChange={(val) => applyFilters({ section_id: val, grade_id: '', division_id: '' })}
                            options={[{ value: '', label: 'جميع المراحل' }, ...sections.map((sec) => ({ value: sec.id, label: sec.name }))]}
                            placeholder="جميع المراحل"
                        />
                        <TransportSelect
                            value={filters.grade_id || ''}
                            onChange={(val) => applyFilters({ grade_id: val, division_id: '' })}
                            options={[{ value: '', label: 'جميع الصفوف' }, ...filterGrades.map((g) => ({ value: g.id, label: g.name }))]}
                            placeholder="جميع الصفوف"
                        />
                        <TransportSelect
                            value={filters.division_id || ''}
                            onChange={(val) => applyFilters({ division_id: val })}
                            options={[{ value: '', label: 'جميع الشعب' }, ...filterDivisions.map((d) => ({ value: d.id, label: d.name }))]}
                            placeholder="جميع الشعب"
                        />
                    </div>
                </div>

                {/* Table */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">الطالب</th>
                                    <th className="px-4 py-2.5 font-semibold">المرحلة</th>
                                    <th className="px-4 py-2.5 font-semibold">الصف</th>
                                    <th className="px-4 py-2.5 font-semibold">الشعبة</th>
                                    <th className="px-4 py-2.5 font-semibold">المسار / الحافلة</th>
                                    <th className="px-4 py-2.5 font-semibold">المحطات</th>
                                    <th className="px-4 py-2.5 font-semibold">الاتجاه</th>
                                    <th className="px-4 py-2.5 font-semibold">الرسوم</th>
                                    <th className="px-4 py-2.5 font-semibold">الحالة</th>
                                    <th className="px-4 py-2.5 font-semibold text-left">إجراءات</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {rows.length === 0 ? (
                                    <tr><td colSpan={10} className="px-4 py-8 text-center text-slate-400">لا توجد اشتراكات مطابقة</td></tr>
                                ) : rows.map((sub) => {
                                    const academic = getSubAcademicInfo(sub);
                                    return (
                                    <tr key={sub.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                        <td className="px-4 py-2.5">
                                            <div className="font-semibold text-slate-900 dark:text-white">{sub.student?.user?.name || `#${sub.student_id}`}</div>
                                        </td>
                                        <td className="px-4 py-2.5 text-xs text-slate-700 dark:text-slate-300">{academic.sectionName}</td>
                                        <td className="px-4 py-2.5 text-xs text-slate-700 dark:text-slate-300">{academic.gradeName}</td>
                                        <td className="px-4 py-2.5 text-xs text-slate-700 dark:text-slate-300">{academic.divisionName}</td>
                                        <td className="px-4 py-2.5 text-xs">
                                            <div className="font-semibold text-slate-800 dark:text-slate-200">{sub.route?.name || '—'}</div>
                                            <div className="text-slate-500">حافلة: {sub.route?.vehicle?.bus_number || '—'} {sub.seat_number ? `| مقعد ${sub.seat_number}` : ''}</div>
                                        </td>
                                        <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-400">
                                            <div>صعود: {sub.pickup_stop?.name || '—'}</div>
                                            <div>نزول: {sub.dropoff_stop?.name || '—'}</div>
                                        </td>
                                        <td className="px-4 py-2.5 text-xs">{directionLabel(sub.direction)}</td>
                                        <td className="px-4 py-2.5 tabular-nums font-medium text-xs">{sub.agreed_fee !== null && sub.agreed_fee !== '' ? fmtMoney(sub.agreed_fee) : '—'}</td>
                                        <td className="px-4 py-2.5">{statusBadge(sub.status)}</td>
                                        <td className="px-4 py-2.5 text-left space-x-1 space-x-reverse whitespace-nowrap">
                                            <button title="بطاقة QR" onClick={() => setQrSub(sub)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-primary-600"><QrCode size={14} /></button>
                                            <button title="تعديل" onClick={() => openEdit(sub)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-primary-600"><Pencil size={14} /></button>
                                            {sub.status !== 'cancelled' && (
                                                <>
                                                    <button title="نقل لمسار آخر" onClick={() => openTransfer(sub)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-sky-600"><ArrowLeftRight size={14} /></button>
                                                    {sub.status === 'active' && (
                                                        <button title="تعليق مؤقت" onClick={() => openReasonModal('suspend', sub)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-amber-600"><PauseCircle size={14} /></button>
                                                    )}
                                                    {sub.status === 'suspended' && (
                                                        <button title="إعادة تفعيل" onClick={() => reactivateSub(sub)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-emerald-600"><RotateCcw size={14} /></button>
                                                    )}
                                                    <button title="إلغاء الاشتراك" onClick={() => openReasonModal('cancel', sub)} className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:text-rose-600"><XCircle size={14} /></button>
                                                </>
                                            )}
                                        </td>
                                    </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {/* Pagination */}
                    {subscriptions.last_page > 1 && (
                        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 px-4 py-3 border-t border-slate-200 dark:border-slate-700/80 bg-slate-50/60 dark:bg-slate-800/40 text-xs">
                            <span className="text-slate-500 tabular-nums">
                                عرض {subscriptions.from ?? 0} – {subscriptions.to ?? 0} من أصل {subscriptions.total ?? 0}
                            </span>
                            <div className="flex flex-wrap items-center gap-1">
                                {(subscriptions.links || []).map((link, idx) => (
                                    <Link
                                        key={idx}
                                        href={link.url || '#'}
                                        preserveScroll
                                        className={`px-2.5 py-1 rounded border text-xs ${
                                            link.active
                                                ? 'bg-primary-600 text-white border-primary-600 font-semibold'
                                                : link.url
                                                    ? 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-300 dark:border-slate-700 hover:border-primary-400'
                                                    : 'bg-slate-100 dark:bg-slate-800 text-slate-400 border-slate-200 dark:border-slate-700 pointer-events-none'
                                        }`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                    />
                                ))}
                            </div>
                        </div>
                    )}
                </div>
            </div>

            {/* Create / Edit Modal */}
            {modalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 overflow-y-auto">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-lg overflow-hidden my-6">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold">{editing ? 'تعديل اشتراك النقل' : 'تسجيل اشتراك نقل جديد'}</h3>
                            <button onClick={() => setModalOpen(false)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submit} className="p-4 space-y-3 max-h-[80vh] overflow-y-auto">
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                {!editing ? (
                                    <>
                                        <div className="sm:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                            <div>
                                                <label className="block text-xs font-semibold mb-1">المرحلة</label>
                                                <TransportSelect
                                                    value={modalSectionId}
                                                    onChange={(val) => {
                                                        setModalSectionId(val);
                                                        setModalGradeId('');
                                                        setModalDivisionId('');
                                                        form.setData('student_id', '');
                                                    }}
                                                    options={[{ value: '', label: 'الكل' }, ...sections.map((sec) => ({ value: String(sec.id), label: sec.name }))]}
                                                    placeholder="الكل"
                                                />
                                            </div>
                                            <div>
                                                <label className="block text-xs font-semibold mb-1">الصف</label>
                                                <TransportSelect
                                                    value={modalGradeId}
                                                    onChange={(val) => {
                                                        setModalGradeId(val);
                                                        setModalDivisionId('');
                                                        form.setData('student_id', '');
                                                    }}
                                                    options={[{ value: '', label: 'الكل' }, ...modalGrades.map((g) => ({ value: String(g.id), label: g.name }))]}
                                                    placeholder="الكل"
                                                />
                                            </div>
                                            <div>
                                                <label className="block text-xs font-semibold mb-1">الشعبة</label>
                                                <TransportSelect
                                                    value={modalDivisionId}
                                                    onChange={(val) => {
                                                        setModalDivisionId(val);
                                                        form.setData('student_id', '');
                                                    }}
                                                    options={[{ value: '', label: 'الكل' }, ...modalDivisions.map((d) => ({ value: String(d.id), label: d.name }))]}
                                                    placeholder="الكل"
                                                />
                                            </div>
                                        </div>
                                        <div className="sm:col-span-2">
                                            <label className="block text-xs font-semibold mb-1">الطالب *</label>
                                            <TransportSelect
                                                required
                                                value={form.data.student_id}
                                                onChange={(val) => form.setData('student_id', val)}
                                                options={filteredModalStudents.map((s) => ({
                                                    value: s.id,
                                                    label: `${s.name}${s.grade_label ? ` (${s.grade_label})` : ''}${s.has_active_subscription ? ' [مشترك بالفعل]' : s.wants_transport ? ' [بانتظار التوزيع]' : ''}`,
                                                    isDisabled: Boolean(s.has_active_subscription),
                                                }))}
                                                placeholder="اختر الطالب..."
                                            />
                                            {form.errors.student_id && <p className="text-xs text-rose-600 mt-1">{form.errors.student_id}</p>}
                                        </div>
                                    </>
                                ) : (
                                    <div className="sm:col-span-2 grid grid-cols-3 gap-2 p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/80 text-xs">
                                        {(() => {
                                            const info = getSubAcademicInfo(editing);
                                            return (
                                                <>
                                                    <div><span className="text-slate-500">المرحلة:</span> <span className="font-semibold">{info.sectionName}</span></div>
                                                    <div><span className="text-slate-500">الصف:</span> <span className="font-semibold">{info.gradeName}</span></div>
                                                    <div><span className="text-slate-500">الشعبة:</span> <span className="font-semibold">{info.divisionName}</span></div>
                                                </>
                                            );
                                        })()}
                                    </div>
                                )}
                                <div className="sm:col-span-2">
                                    <label className="block text-xs font-semibold mb-1">المسار *</label>
                                    <TransportSelect
                                        required
                                        value={form.data.route_id}
                                        onChange={(val) => form.setData({ ...form.data, route_id: val, pickup_stop_id: '', dropoff_stop_id: '' })}
                                        options={routes.map((r) => ({
                                            value: r.id,
                                            label: `${r.name} (${r.active_subscriptions_count ?? 0}/${r.vehicle?.capacity ?? '∞'})`,
                                        }))}
                                        placeholder="اختر المسار..."
                                    />
                                    {form.errors.route_id && <p className="text-xs text-rose-600 mt-1">{form.errors.route_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">محطة الصعود</label>
                                    <TransportSelect
                                        value={form.data.pickup_stop_id}
                                        onChange={(val) => form.setData('pickup_stop_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...(selectedRoute?.stops || []).map((st) => ({ value: st.id, label: st.name }))]}
                                        placeholder="اختر المحطة..."
                                    />
                                    {form.errors.pickup_stop_id && <p className="text-xs text-rose-600 mt-1">{form.errors.pickup_stop_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">محطة النزول</label>
                                    <TransportSelect
                                        value={form.data.dropoff_stop_id}
                                        onChange={(val) => form.setData('dropoff_stop_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...(selectedRoute?.stops || []).map((st) => ({ value: st.id, label: st.name }))]}
                                        placeholder="اختر المحطة..."
                                    />
                                    {form.errors.dropoff_stop_id && <p className="text-xs text-rose-600 mt-1">{form.errors.dropoff_stop_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الاتجاه *</label>
                                    <TransportSelect
                                        required
                                        value={form.data.direction}
                                        onChange={(val) => form.setData('direction', val)}
                                        options={[
                                            { value: 'round_trip', label: 'ذهاب وعودة' },
                                            { value: 'pickup_only', label: 'ذهاب فقط' },
                                            { value: 'dropoff_only', label: 'عودة فقط' },
                                        ]}
                                        placeholder="اختر الاتجاه..."
                                    />
                                    {form.errors.direction && <p className="text-xs text-rose-600 mt-1">{form.errors.direction}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الرسوم المتفق عليها ({currencySymbol})</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        placeholder={suggestedFee !== null ? `تلقائي: ${suggestedFee.toFixed(2)}` : 'تلقائي من المنطقة'}
                                        value={form.data.agreed_fee}
                                        onChange={(e) => form.setData('agreed_fee', e.target.value)}
                                        className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 tabular-nums"
                                    />
                                    {form.errors.agreed_fee && <p className="text-xs text-rose-600 mt-1">{form.errors.agreed_fee}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">رقم المقعد</label>
                                    <input type="text" value={form.data.seat_number} onChange={(e) => form.setData('seat_number', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.seat_number && <p className="text-xs text-rose-600 mt-1">{form.errors.seat_number}</p>}
                                </div>
                                {editing && (
                                    <div>
                                        <label className="block text-xs font-semibold mb-1">الحالة</label>
                                        <TransportSelect
                                            value={form.data.status}
                                            onChange={(val) => form.setData('status', val)}
                                            options={[
                                                { value: 'active', label: 'نشط' },
                                                { value: 'suspended', label: 'معلق' },
                                                { value: 'cancelled', label: 'ملغي' },
                                            ]}
                                            placeholder="اختر الحالة..."
                                        />
                                        {form.errors.status && <p className="text-xs text-rose-600 mt-1">{form.errors.status}</p>}
                                    </div>
                                )}
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ البدء</label>
                                    <input type="date" value={form.data.start_date} onChange={(e) => form.setData('start_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.start_date && <p className="text-xs text-rose-600 mt-1">{form.errors.start_date}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ الانتهاء</label>
                                    <input type="date" value={form.data.end_date} onChange={(e) => form.setData('end_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.end_date && <p className="text-xs text-rose-600 mt-1">{form.errors.end_date}</p>}
                                </div>
                                <div className="sm:col-span-2">
                                    <label className="block text-xs font-semibold mb-1">ملاحظات</label>
                                    <textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {form.errors.notes && <p className="text-xs text-rose-600 mt-1">{form.errors.notes}</p>}
                                </div>
                            </div>
                            <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setModalOpen(false)} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700">إلغاء</button>
                                <button type="submit" disabled={form.processing} className="px-4 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">حفظ</button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Transfer Modal */}
            {transferTarget && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-md overflow-hidden">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold">نقل الطالب: {transferTarget.student?.user?.name}</h3>
                            <button onClick={() => setTransferTarget(null)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submitTransfer} className="p-4 space-y-3">
                            <div>
                                <label className="block text-xs font-semibold mb-1">المسار الجديد *</label>
                                <TransportSelect
                                    required
                                    value={transferForm.data.route_id}
                                    onChange={(val) => transferForm.setData({ ...transferForm.data, route_id: val, pickup_stop_id: '', dropoff_stop_id: '' })}
                                    options={routes.map((r) => ({ value: r.id, label: `${r.name} (${r.active_subscriptions_count ?? 0}/${r.vehicle?.capacity ?? '∞'})` }))}
                                    placeholder="اختر المسار..."
                                />
                                {transferForm.errors.route_id && <p className="text-xs text-rose-600 mt-1">{transferForm.errors.route_id}</p>}
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold mb-1">محطة الصعود</label>
                                    <TransportSelect
                                        value={transferForm.data.pickup_stop_id}
                                        onChange={(val) => transferForm.setData('pickup_stop_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...(selectedTransferRoute?.stops || []).map((st) => ({ value: st.id, label: st.name }))]}
                                        placeholder="اختر المحطة..."
                                    />
                                    {transferForm.errors.pickup_stop_id && <p className="text-xs text-rose-600 mt-1">{transferForm.errors.pickup_stop_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">محطة النزول</label>
                                    <TransportSelect
                                        value={transferForm.data.dropoff_stop_id}
                                        onChange={(val) => transferForm.setData('dropoff_stop_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...(selectedTransferRoute?.stops || []).map((st) => ({ value: st.id, label: st.name }))]}
                                        placeholder="اختر المحطة..."
                                    />
                                    {transferForm.errors.dropoff_stop_id && <p className="text-xs text-rose-600 mt-1">{transferForm.errors.dropoff_stop_id}</p>}
                                </div>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold mb-1">رقم المقعد الجديد</label>
                                <input type="text" value={transferForm.data.seat_number} onChange={(e) => transferForm.setData('seat_number', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                {transferForm.errors.seat_number && <p className="text-xs text-rose-600 mt-1">{transferForm.errors.seat_number}</p>}
                            </div>
                            <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setTransferTarget(null)} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700">إلغاء</button>
                                <button type="submit" disabled={transferForm.processing} className="px-4 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white">تأكيد النقل</button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Suspend / Cancel Reason Modal */}
            {reasonModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-md overflow-hidden">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold">
                                {reasonModal.type === 'suspend' ? 'تعليق اشتراك النقل مؤقتاً' : 'إلغاء اشتراك النقل'}
                            </h3>
                            <button onClick={() => setReasonModal(null)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submitReasonModal} className="p-4 space-y-3">
                            <p className="text-xs text-slate-600 dark:text-slate-400">
                                الطالب: <strong className="text-slate-900 dark:text-white">{reasonModal.sub.student?.user?.name}</strong>
                            </p>
                            <div>
                                <label className="block text-xs font-semibold mb-1">السبب (اختياري)</label>
                                <textarea rows={3} value={reasonForm.data.reason} onChange={(e) => reasonForm.setData('reason', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                {reasonForm.errors.reason && <p className="text-xs text-rose-600 mt-1">{reasonForm.errors.reason}</p>}
                            </div>
                            <div className="flex justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setReasonModal(null)} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700">إلغاء</button>
                                <button
                                    type="submit"
                                    disabled={reasonForm.processing}
                                    className={`px-4 py-1.5 text-sm font-semibold rounded-md text-white ${reasonModal.type === 'suspend' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-rose-600 hover:bg-rose-700'}`}
                                >
                                    {reasonModal.type === 'suspend' ? 'تأكيد التعليق' : 'تأكيد الإلغاء'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* Bulk Assign Modal */}
            {bulkModalOpen && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 overflow-y-auto">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-3xl overflow-hidden my-6">
                        <div className="flex items-center justify-between px-4 py-3 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold flex items-center gap-2">
                                <Users size={16} className="text-primary-600" />
                                التوزيع الجماعي للطلاب على مسار
                            </h3>
                            <button onClick={() => setBulkModalOpen(false)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <form onSubmit={submitBulk} className="p-4 space-y-4 max-h-[82vh] overflow-y-auto">
                            {/* Route settings */}
                            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 p-3 rounded-lg border border-slate-200 dark:border-slate-700/80 bg-slate-50/60 dark:bg-slate-800/30">
                                <div className="sm:col-span-2 lg:col-span-3">
                                    <label className="block text-xs font-semibold mb-1">المسار *</label>
                                    <TransportSelect
                                        required
                                        value={bulkForm.data.route_id}
                                        onChange={(val) => bulkForm.setData({ ...bulkForm.data, route_id: val, pickup_stop_id: '', dropoff_stop_id: '' })}
                                        options={routes.map((r) => {
                                            const cap = Number(r.vehicle?.capacity || 0);
                                            const active = Number(r.active_subscriptions_count || 0);
                                            const remText = cap > 0 ? ` — متاح ${Math.max(0, cap - active)}` : '';
                                            return {
                                                value: r.id,
                                                label: `${r.name} (${active}/${cap || '∞'}${remText})`,
                                            };
                                        })}
                                        placeholder="اختر المسار..."
                                    />
                                    {bulkForm.errors.route_id && <p className="text-xs text-rose-600 mt-1">{bulkForm.errors.route_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">محطة الصعود</label>
                                    <TransportSelect
                                        value={bulkForm.data.pickup_stop_id}
                                        onChange={(val) => bulkForm.setData('pickup_stop_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...(selectedBulkRoute?.stops || []).map((st) => ({ value: st.id, label: st.name }))]}
                                        placeholder="اختر المحطة..."
                                    />
                                    {bulkForm.errors.pickup_stop_id && <p className="text-xs text-rose-600 mt-1">{bulkForm.errors.pickup_stop_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">محطة النزول</label>
                                    <TransportSelect
                                        value={bulkForm.data.dropoff_stop_id}
                                        onChange={(val) => bulkForm.setData('dropoff_stop_id', val)}
                                        options={[{ value: '', label: 'غير محدد' }, ...(selectedBulkRoute?.stops || []).map((st) => ({ value: st.id, label: st.name }))]}
                                        placeholder="اختر المحطة..."
                                    />
                                    {bulkForm.errors.dropoff_stop_id && <p className="text-xs text-rose-600 mt-1">{bulkForm.errors.dropoff_stop_id}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الاتجاه *</label>
                                    <TransportSelect
                                        required
                                        value={bulkForm.data.direction}
                                        onChange={(val) => bulkForm.setData('direction', val)}
                                        options={[
                                            { value: 'round_trip', label: 'ذهاب وعودة' },
                                            { value: 'pickup_only', label: 'ذهاب فقط' },
                                            { value: 'dropoff_only', label: 'عودة فقط' },
                                        ]}
                                        placeholder="اختر الاتجاه..."
                                    />
                                    {bulkForm.errors.direction && <p className="text-xs text-rose-600 mt-1">{bulkForm.errors.direction}</p>}
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الرسوم ({currencySymbol})</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        placeholder={bulkSuggestedFee !== null ? `تلقائي: ${bulkSuggestedFee.toFixed(2)}` : 'تلقائي من المنطقة'}
                                        value={bulkForm.data.agreed_fee}
                                        onChange={(e) => bulkForm.setData('agreed_fee', e.target.value)}
                                        className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 tabular-nums"
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ البدء</label>
                                    <input type="date" value={bulkForm.data.start_date} onChange={(e) => bulkForm.setData('start_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">تاريخ الانتهاء</label>
                                    <input type="date" value={bulkForm.data.end_date} onChange={(e) => bulkForm.setData('end_date', e.target.value)} className="w-full px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                                    {bulkForm.errors.end_date && <p className="text-xs text-rose-600 mt-1">{bulkForm.errors.end_date}</p>}
                                </div>
                                <div className="sm:col-span-2 lg:col-span-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1">
                                    <label className="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-300">
                                        <input
                                            type="checkbox"
                                            checked={bulkForm.data.auto_assign_seats}
                                            onChange={(e) => bulkForm.setData('auto_assign_seats', e.target.checked)}
                                            className="rounded border-slate-300"
                                        />
                                        ترقيم المقاعد تلقائياً (مع تخطي المقاعد المحجوزة مسبقاً)
                                    </label>
                                </div>
                            </div>

                            {/* Student Selection */}
                            <div className="space-y-2.5">
                                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                                    <TransportSelect
                                        value={bulkSectionId}
                                        onChange={(val) => { setBulkSectionId(val); setBulkGradeId(''); setBulkDivisionId(''); }}
                                        options={[{ value: '', label: 'جميع المراحل' }, ...sections.map((sec) => ({ value: String(sec.id), label: sec.name }))]}
                                        placeholder="جميع المراحل"
                                    />
                                    <TransportSelect
                                        value={bulkGradeId}
                                        onChange={(val) => { setBulkGradeId(val); setBulkDivisionId(''); }}
                                        options={[{ value: '', label: 'جميع الصفوف' }, ...bulkGrades.map((g) => ({ value: String(g.id), label: g.name }))]}
                                        placeholder="جميع الصفوف"
                                    />
                                    <TransportSelect
                                        value={bulkDivisionId}
                                        onChange={(val) => setBulkDivisionId(val)}
                                        options={[{ value: '', label: 'جميع الشعب' }, ...bulkDivisions.map((d) => ({ value: String(d.id), label: d.name }))]}
                                        placeholder="جميع الشعب"
                                    />
                                    <div className="relative">
                                        <Search size={14} className="absolute right-3 top-2.5 text-slate-400 pointer-events-none" />
                                        <input
                                            type="text"
                                            value={bulkSearch}
                                            onChange={(e) => setBulkSearch(e.target.value)}
                                            placeholder="بحث باسم الطالب..."
                                            className="w-full pr-8 pl-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800"
                                        />
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs px-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <label className="inline-flex items-center gap-1.5 font-semibold text-slate-700 dark:text-slate-300">
                                            <input type="checkbox" checked={bulkOnlyPending} onChange={(e) => setBulkOnlyPending(e.target.checked)} className="rounded border-slate-300" />
                                            المنتظرون للتوزيع فقط ({pendingAssignmentStudents.length})
                                        </label>
                                        <button type="button" onClick={selectAllVisibleBulk} className="px-2 py-1 rounded border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800">
                                            تحديد كل الظاهرين ({bulkEligibleStudents.length})
                                        </button>
                                        <button type="button" onClick={clearBulkSelection} className="px-2 py-1 rounded border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800">
                                            إلغاء التحديد
                                        </button>
                                    </div>
                                    <div className={`px-2.5 py-1 rounded border font-bold tabular-nums ${
                                        bulkOverCapacity
                                            ? 'border-rose-300 bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800'
                                            : 'border-slate-200 bg-slate-50 text-slate-800 dark:bg-slate-800 dark:text-slate-200 dark:border-slate-700'
                                    }`}>
                                        المختارون: {bulkSelectedCount}
                                        {bulkAvailableSeats !== null && ` / المتاح في المسار: ${bulkAvailableSeats}`}
                                    </div>
                                </div>

                                {bulkForm.errors.student_ids && (
                                    <div className="p-2 rounded-md border border-rose-200 bg-rose-50 dark:bg-rose-950/30 dark:border-rose-800 text-xs font-semibold text-rose-700 dark:text-rose-300">
                                        {bulkForm.errors.student_ids}
                                    </div>
                                )}

                                <div className="border border-slate-200 dark:border-slate-700/80 rounded-lg max-h-56 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                    {bulkEligibleStudents.length === 0 ? (
                                        <div className="px-4 py-6 text-center text-xs text-slate-400">لا يوجد طلاب غير مشتركين مطابقون للتصفية الحالية</div>
                                    ) : bulkEligibleStudents.map((s) => {
                                        const checked = bulkForm.data.student_ids.includes(s.id);
                                        return (
                                            <label
                                                key={s.id}
                                                className={`flex items-center justify-between gap-3 px-3 py-2 text-xs cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50 ${checked ? 'bg-primary-50/50 dark:bg-primary-950/20' : ''}`}
                                            >
                                                <span className="flex items-center gap-2.5">
                                                    <input
                                                        type="checkbox"
                                                        checked={checked}
                                                        onChange={() => toggleBulkStudent(s.id)}
                                                        className="rounded border-slate-300"
                                                    />
                                                    <span className="font-semibold text-slate-900 dark:text-white">{s.name}</span>
                                                    {s.wants_transport && (
                                                        <span className="px-1.5 py-0.5 text-[10px] font-semibold rounded border border-amber-200 bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800">
                                                            بانتظار التوزيع
                                                        </span>
                                                    )}
                                                </span>
                                                <span className="text-slate-500">{s.grade_label || '—'}</span>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setBulkModalOpen(false)} className="px-3 py-1.5 text-sm rounded-md border border-slate-300 dark:border-slate-700">إلغاء</button>
                                <button
                                    type="submit"
                                    disabled={bulkForm.processing || bulkSelectedCount === 0 || bulkOverCapacity}
                                    className="px-4 py-1.5 text-sm font-semibold rounded-md bg-primary-600 hover:bg-primary-700 text-white disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    توزيع ({bulkSelectedCount}) طالب
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}

            {/* QR Modal */}
            {qrSub && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px] w-full max-w-sm p-5 text-center space-y-3">
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-bold">بطاقة صعود الطالب</h3>
                            <button onClick={() => setQrSub(null)} className="p-1 text-slate-400 hover:text-slate-600"><X size={18} /></button>
                        </div>
                        <div className="inline-block p-3 bg-white border border-slate-200 rounded-md">
                            <QRCode value={`TRANSPORT:STU:${qrSub.student_id}`} size={160} />
                        </div>
                        <div className="text-sm font-bold text-slate-900 dark:text-white">{qrSub.student?.user?.name}</div>
                        <div className="text-xs text-slate-500">
                            المسار: {qrSub.route?.name || '—'} | الحافلة: {qrSub.route?.vehicle?.bus_number || '—'}
                        </div>
                        <div className="text-xs font-mono bg-slate-100 dark:bg-slate-800 px-2 py-1 rounded inline-block">
                            TRANSPORT:STU:{qrSub.student_id}
                        </div>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
