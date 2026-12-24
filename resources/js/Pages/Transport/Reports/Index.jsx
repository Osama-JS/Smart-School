import React, { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TransportSelect from '@/Components/Transport/TransportSelect';
import { BarChart, FileSpreadsheet, Printer, QrCode, ShieldAlert, AlertCircle } from 'lucide-react';

export default function TransportReportsIndex({
    routes = [],
    trips = [],
    vehicles = [],
    sections = [],
    grades = [],
    divisions = [],
    currencySymbol = 'ريال',
    summary = {},
    defaultDates = {},
    branchId,
    branches = [],
    canSwitchBranches = false,
}) {
    const [rosterRouteId, setRosterRouteId] = useState(routes[0]?.id ? String(routes[0].id) : '');
    const [qrRouteId, setQrRouteId] = useState('');
    const [qrVehicleId, setQrVehicleId] = useState('');
    const [placardRouteId, setPlacardRouteId] = useState('');
    const [placardVehicleId, setPlacardVehicleId] = useState('');
    const [cardsGradeSectionId, setCardsGradeSectionId] = useState('');
    const [cardsGradeGradeId, setCardsGradeGradeId] = useState('');
    const [cardsGradeDivisionId, setCardsGradeDivisionId] = useState('');
    const [cardsGradeRouteId, setCardsGradeRouteId] = useState('');
    const [nonSubSectionId, setNonSubSectionId] = useState('');
    const [nonSubGradeId, setNonSubGradeId] = useState('');
    const [nonSubDivisionId, setNonSubDivisionId] = useState('');
    const [tripId, setTripId] = useState(trips[0]?.id ? String(trips[0].id) : '');
    const [dateFrom, setDateFrom] = useState(defaultDates.from || '');
    const [dateTo, setDateTo] = useState(defaultDates.to || '');
    const [attendanceRouteId, setAttendanceRouteId] = useState('');
    const [attendancePeriod, setAttendancePeriod] = useState('');
    const [attendanceStatus, setAttendanceStatus] = useState('');
    const [unassignedSectionId, setUnassignedSectionId] = useState('');
    const [unassignedGradeId, setUnassignedGradeId] = useState('');
    const [unassignedDivisionId, setUnassignedDivisionId] = useState('');
    const [unassignedFeeMode, setUnassignedFeeMode] = useState('all');
    const [docStatus, setDocStatus] = useState('');
    const [vehicleStatus, setVehicleStatus] = useState('');
    const [feesRouteId, setFeesRouteId] = useState('');
    const [feesStatus, setFeesStatus] = useState('active');
    const [gradeSectionId, setGradeSectionId] = useState('');
    const [gradeGradeId, setGradeGradeId] = useState('');
    const [gradeDivisionId, setGradeDivisionId] = useState('');
    const [gradeRouteId, setGradeRouteId] = useState('');
    const [detRouteId, setDetRouteId] = useState('');
    const [detVehicleId, setDetVehicleId] = useState('');
    const [detSectionId, setDetSectionId] = useState('');
    const [detGradeId, setDetGradeId] = useState('');
    const [detDivisionId, setDetDivisionId] = useState('');
    const [detDirection, setDetDirection] = useState('');
    const [detStatus, setDetStatus] = useState('active');

    useEffect(() => {
        setRosterRouteId(routes[0]?.id ? String(routes[0].id) : '');
        setQrRouteId('');
        setQrVehicleId('');
        setPlacardRouteId('');
        setPlacardVehicleId('');
        setCardsGradeSectionId('');
        setCardsGradeGradeId('');
        setCardsGradeDivisionId('');
        setCardsGradeRouteId('');
        setNonSubSectionId('');
        setNonSubGradeId('');
        setNonSubDivisionId('');
        setAttendanceRouteId('');
        setAttendanceStatus('');
        setUnassignedSectionId('');
        setUnassignedGradeId('');
        setUnassignedDivisionId('');
        setFeesRouteId('');
        setGradeSectionId('');
        setGradeGradeId('');
        setGradeDivisionId('');
        setGradeRouteId('');
        setDetRouteId('');
        setDetVehicleId('');
        setDetSectionId('');
        setDetGradeId('');
        setDetDivisionId('');
        setDetDirection('');
        setTripId(trips[0]?.id ? String(trips[0].id) : '');
    }, [branchId, routes, trips]);

    const filteredGrades = gradeSectionId
        ? grades.filter((g) => String(g.section_id) === String(gradeSectionId))
        : grades;

    const filteredDivisions = gradeGradeId
        ? divisions.filter((d) => String(d.grade_id) === String(gradeGradeId))
        : gradeSectionId
            ? divisions.filter((d) => filteredGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const detFilteredGrades = detSectionId
        ? grades.filter((g) => String(g.section_id) === String(detSectionId))
        : grades;

    const detFilteredDivisions = detGradeId
        ? divisions.filter((d) => String(d.grade_id) === String(detGradeId))
        : detSectionId
            ? divisions.filter((d) => detFilteredGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const unassignedFilteredGrades = unassignedSectionId
        ? grades.filter((g) => String(g.section_id) === String(unassignedSectionId))
        : grades;

    const unassignedFilteredDivisions = unassignedGradeId
        ? divisions.filter((d) => String(d.grade_id) === String(unassignedGradeId))
        : unassignedSectionId
            ? divisions.filter((d) => unassignedFilteredGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const cardsFilteredGrades = cardsGradeSectionId
        ? grades.filter((g) => String(g.section_id) === String(cardsGradeSectionId))
        : grades;

    const cardsFilteredDivisions = cardsGradeGradeId
        ? divisions.filter((d) => String(d.grade_id) === String(cardsGradeGradeId))
        : cardsGradeSectionId
            ? divisions.filter((d) => cardsFilteredGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const nonSubFilteredGrades = nonSubSectionId
        ? grades.filter((g) => String(g.section_id) === String(nonSubSectionId))
        : grades;

    const nonSubFilteredDivisions = nonSubGradeId
        ? divisions.filter((d) => String(d.grade_id) === String(nonSubGradeId))
        : nonSubSectionId
            ? divisions.filter((d) => nonSubFilteredGrades.some((g) => String(g.id) === String(d.grade_id)))
            : divisions;

    const invalidDateRange = Boolean(dateFrom && dateTo && dateFrom > dateTo);

    const kpiCards = [
        {
            label: 'المسارات النشطة',
            value: summary.routes_count ?? routes.length,
            sub: 'ضمن السنة الدراسية الحالية',
            tone: 'border-slate-200 dark:border-slate-700/80 text-slate-900 dark:text-white',
        },
        {
            label: 'إجمالي المشتركين',
            value: summary.total_subscriptions ?? 0,
            sub: `من أصل ${summary.total_capacity ?? 0} مقعد`,
            tone: 'border-sky-200 dark:border-sky-800/70 text-sky-700 dark:text-sky-300',
        },
        {
            label: 'نسبة الإشغال العامة',
            value: `${summary.occupancy_pct ?? 0}%`,
            sub: 'متوسط إشغال الحافلات والمسارات',
            tone: (summary.occupancy_pct ?? 0) >= 90
                ? 'border-amber-200 dark:border-amber-800/70 text-amber-700 dark:text-amber-300'
                : 'border-emerald-200 dark:border-emerald-800/70 text-emerald-700 dark:text-emerald-300',
        },
        {
            label: 'وثائق تحتاج متابعة',
            value: summary.docs_issues ?? 0,
            sub: `منتهية: ${summary.docs_expired ?? 0} | قريبة: ${summary.docs_expiring_soon ?? 0}`,
            tone: (summary.docs_expired ?? 0) > 0
                ? 'border-rose-200 dark:border-rose-800/70 text-rose-700 dark:text-rose-300'
                : (summary.docs_expiring_soon ?? 0) > 0
                    ? 'border-amber-200 dark:border-amber-800/70 text-amber-700 dark:text-amber-300'
                    : 'border-slate-200 dark:border-slate-700/80 text-slate-900 dark:text-white',
        },
    ];

    return (
        <AdminLayout activeMenu="تقارير النقل">
            <Head title="تقارير النقل والمواصلات" />

            <div className="space-y-4">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <BarChart size={20} className="text-primary-600" />
                            تقارير النقل والمواصلات
                        </h1>
                        <p className="text-xs text-slate-500 mt-0.5">تصدير كشوفات الركاب، نسب الإشغال، حضور الرحلات، صلاحية الوثائق، وبطاقات الصعود بصيغتي PDF وCSV</p>
                    </div>
                    {canSwitchBranches && branches.length > 0 && (
                        <TransportSelect
                            className="min-w-[180px]"
                            value={branchId || ''}
                            onChange={(val) => router.get(route('transport.reports.index'), { branch_id: val })}
                            options={branches.map((b) => ({ value: b.id, label: b.name }))}
                            placeholder="اختر الفرع..."
                        />
                    )}
                </div>

                {/* KPI Summary */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    {kpiCards.map((card) => (
                        <div key={card.label} className={`bg-white dark:bg-slate-900 border rounded-lg p-3.5 ${card.tone}`}>
                            <div className="text-xs text-slate-500 dark:text-slate-400">{card.label}</div>
                            <div className="text-2xl font-bold mt-1 tabular-nums">{card.value}</div>
                            <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-1 tabular-nums">{card.sub}</div>
                        </div>
                    ))}
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {/* Roster */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">كشف ركاب المسار</h2>
                        <TransportSelect
                            value={rosterRouteId}
                            onChange={(val) => setRosterRouteId(val)}
                            options={[
                                { value: '', label: 'جميع المسارات (لـ CSV)' },
                                ...routes.map((r) => ({ value: String(r.id), label: `${r.name} (${r.active_subscriptions_count ?? 0})` })),
                            ]}
                            placeholder="اختر المسار..."
                        />
                        <div className="flex items-center gap-2">
                            <a href={route('transport.reports.roster.pdf', { branch_id: branchId, route_id: rosterRouteId })} target="_blank" rel="noreferrer" className={`inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors ${!rosterRouteId ? 'pointer-events-none opacity-50' : ''}`}>
                                <Printer size={14} /> PDF
                            </a>
                            <a href={route('transport.reports.roster.csv', { branch_id: branchId, route_id: rosterRouteId || undefined })} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Occupancy */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">تقرير إشغال الحافلات والمسارات</h2>
                        <p className="text-xs text-slate-500">يعرض سعة كل حافلة وعدد المشتركين والمقاعد المتبقية ونسبة الإشغال الإجمالية</p>
                        <div className="flex items-center gap-2">
                            <a href={route('transport.reports.occupancy.pdf', { branch_id: branchId })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                                <Printer size={14} /> PDF
                            </a>
                            <a href={route('transport.reports.occupancy.csv', { branch_id: branchId })} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Boarding Cards (Subscribers) */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">بطائق المشتركين في المواصلات (QR)</h2>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <TransportSelect
                                value={qrRouteId}
                                onChange={(val) => setQrRouteId(val)}
                                options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: String(r.id), label: r.name }))]}
                                placeholder="جميع المسارات"
                            />
                            <TransportSelect
                                value={qrVehicleId}
                                onChange={(val) => setQrVehicleId(val)}
                                options={[
                                    { value: '', label: 'جميع الحافلات' },
                                    ...vehicles.map((v) => ({ value: String(v.id), label: `${v.bus_number || v.school_bus_number}${v.plate_number ? ` — ${v.plate_number}` : ''}` })),
                                ]}
                                placeholder="جميع الحافلات"
                            />
                        </div>
                        <a
                            href={route('transport.reports.boarding-cards.pdf', {
                                branch_id: branchId,
                                route_id: qrRouteId || undefined,
                                vehicle_id: qrVehicleId || undefined,
                            })}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                        >
                            <QrCode size={14} /> طباعة البطاقات PDF
                        </a>
                    </div>

                    {/* Bus Placards */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">لوحات الباصات</h2>
                        <p className="text-xs text-slate-500">لوحة تعريف كبيرة بمقاس A4 أفقي تُعلّق على زجاج الحافلة وتضم الرقم والسائق والمشرف والمحطات</p>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <TransportSelect
                                value={placardRouteId}
                                onChange={(val) => setPlacardRouteId(val)}
                                options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: String(r.id), label: r.name }))]}
                                placeholder="جميع المسارات"
                            />
                            <TransportSelect
                                value={placardVehicleId}
                                onChange={(val) => setPlacardVehicleId(val)}
                                options={[
                                    { value: '', label: 'جميع الحافلات' },
                                    ...vehicles.map((v) => ({ value: String(v.id), label: `${v.bus_number || v.school_bus_number}${v.plate_number ? ` — ${v.plate_number}` : ''}` })),
                                ]}
                                placeholder="جميع الحافلات"
                            />
                        </div>
                        <a
                            href={route('transport.reports.bus-placards.pdf', {
                                branch_id: branchId,
                                route_id: placardRouteId || undefined,
                                vehicle_id: placardVehicleId || undefined,
                            })}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                        >
                            <Printer size={14} /> طباعة لوحات الباصات PDF
                        </a>
                    </div>

                    {/* Subscriber Cards by Grade */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">بطائق المشتركين في المواصلات بالصف</h2>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <TransportSelect
                                value={cardsGradeSectionId}
                                onChange={(val) => { setCardsGradeSectionId(val); setCardsGradeGradeId(''); setCardsGradeDivisionId(''); }}
                                options={[{ value: '', label: 'جميع المراحل' }, ...sections.map((sec) => ({ value: String(sec.id), label: sec.name }))]}
                                placeholder="جميع المراحل"
                            />
                            <TransportSelect
                                value={cardsGradeGradeId}
                                onChange={(val) => { setCardsGradeGradeId(val); setCardsGradeDivisionId(''); }}
                                options={[{ value: '', label: 'جميع الصفوف' }, ...cardsFilteredGrades.map((g) => ({ value: String(g.id), label: g.name }))]}
                                placeholder="جميع الصفوف"
                            />
                            <TransportSelect
                                value={cardsGradeDivisionId}
                                onChange={(val) => setCardsGradeDivisionId(val)}
                                options={[{ value: '', label: 'جميع الشعب' }, ...cardsFilteredDivisions.map((d) => ({ value: String(d.id), label: d.name }))]}
                                placeholder="جميع الشعب"
                            />
                            <TransportSelect
                                value={cardsGradeRouteId}
                                onChange={(val) => setCardsGradeRouteId(val)}
                                options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: String(r.id), label: r.name }))]}
                                placeholder="جميع المسارات"
                            />
                        </div>
                        <a
                            href={route('transport.reports.boarding-cards.pdf', {
                                branch_id: branchId,
                                group_by_grade: 1,
                                section_id: cardsGradeSectionId || undefined,
                                grade_id: cardsGradeGradeId || undefined,
                                division_id: cardsGradeDivisionId || undefined,
                                route_id: cardsGradeRouteId || undefined,
                            })}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                        >
                            <QrCode size={14} /> طباعة بطاقات الصف PDF
                        </a>
                    </div>

                    {/* Non-Subscribers Cards */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">بطائق غير المشتركين في المواصلات</h2>
                        <p className="text-xs text-slate-500">بطاقات انصراف مميّزة للطلاب غير المشتركين في الباصات مع بيانات ولي الأمر</p>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <TransportSelect
                                value={nonSubSectionId}
                                onChange={(val) => { setNonSubSectionId(val); setNonSubGradeId(''); setNonSubDivisionId(''); }}
                                options={[{ value: '', label: 'جميع المراحل' }, ...sections.map((sec) => ({ value: String(sec.id), label: sec.name }))]}
                                placeholder="جميع المراحل"
                            />
                            <TransportSelect
                                value={nonSubGradeId}
                                onChange={(val) => { setNonSubGradeId(val); setNonSubDivisionId(''); }}
                                options={[{ value: '', label: 'جميع الصفوف' }, ...nonSubFilteredGrades.map((g) => ({ value: String(g.id), label: g.name }))]}
                                placeholder="جميع الصفوف"
                            />
                            <TransportSelect
                                value={nonSubDivisionId}
                                onChange={(val) => setNonSubDivisionId(val)}
                                options={[{ value: '', label: 'جميع الشعب' }, ...nonSubFilteredDivisions.map((d) => ({ value: String(d.id), label: d.name }))]}
                                placeholder="جميع الشعب"
                            />
                        </div>
                        <a
                            href={route('transport.reports.non-subscribers-cards.pdf', {
                                branch_id: branchId,
                                section_id: nonSubSectionId || undefined,
                                grade_id: nonSubGradeId || undefined,
                                division_id: nonSubDivisionId || undefined,
                            })}
                            target="_blank"
                            rel="noreferrer"
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-slate-700 text-white hover:bg-slate-800 transition-colors"
                        >
                            <Printer size={14} /> طباعة بطاقات غير المشتركين PDF
                        </a>
                    </div>

                    {/* Documents Expiry */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                            <ShieldAlert size={15} className="text-amber-600" />
                            تقرير صلاحية وثائق الحافلات والسائقين
                        </h2>
                        <TransportSelect
                            value={docStatus}
                            onChange={(val) => setDocStatus(val)}
                            options={[
                                { value: '', label: 'جميع الحافلات' },
                                { value: 'issues', label: 'المنتهية والقريبة من الانتهاء' },
                                { value: 'expired', label: 'المنتهية فقط' },
                                { value: 'expiring_soon', label: 'قريبة الانتهاء فقط (خلال 30 يوماً)' },
                            ]}
                            placeholder="جميع الحافلات"
                        />
                        <div className="flex items-center gap-2">
                            <a href={route('transport.reports.documents.pdf', { branch_id: branchId, status: docStatus || undefined })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                                <Printer size={14} /> PDF
                            </a>
                            <a href={route('transport.reports.documents.csv', { branch_id: branchId, status: docStatus || undefined })} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Vehicles Directory */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">كشف بيانات الباصات</h2>
                        <p className="text-xs text-slate-500">كشف شامل لبيانات الحافلات والكرت والرخص والتأمين والسائق ودرجته الوظيفية والمسارات</p>
                        <TransportSelect
                            value={vehicleStatus}
                            onChange={(val) => setVehicleStatus(val)}
                            options={[
                                { value: '', label: 'جميع الحافلات' },
                                { value: 'active', label: 'النشطة فقط' },
                                { value: 'inactive', label: 'المتوقفة فقط' },
                            ]}
                            placeholder="جميع الحافلات"
                        />
                        <div className="flex items-center gap-2">
                            <a href={route('transport.reports.vehicles.pdf', { branch_id: branchId, status: vehicleStatus || undefined })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                                <Printer size={14} /> PDF
                            </a>
                            <a href={route('transport.reports.vehicles.csv', { branch_id: branchId, status: vehicleStatus || undefined })} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Subscribers with Fees */}
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">كشوفات المشتركين في الباصات مع الرسوم</h2>
                        <p className="text-xs text-slate-500">مجمّع حسب المسار والحافلة مع الرسوم المتفق عليها ({currencySymbol}) والمجاميع الفرعية والإجمالية</p>
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <TransportSelect
                                value={feesRouteId}
                                onChange={(val) => setFeesRouteId(val)}
                                options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: String(r.id), label: r.name }))]}
                                placeholder="جميع المسارات"
                            />
                            <TransportSelect
                                value={feesStatus}
                                onChange={(val) => setFeesStatus(val)}
                                options={[
                                    { value: 'active', label: 'النشطة فقط' },
                                    { value: 'all', label: 'جميع الحالات' },
                                    { value: 'suspended', label: 'المعلقة فقط' },
                                    { value: 'cancelled', label: 'الملغاة فقط' },
                                ]}
                                placeholder="النشطة فقط"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <a href={route('transport.reports.subscribers-fees.pdf', { branch_id: branchId, route_id: feesRouteId || undefined, status: feesStatus })} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                                <Printer size={14} /> PDF
                            </a>
                            <a href={route('transport.reports.subscribers-fees.csv', { branch_id: branchId, route_id: feesRouteId || undefined, status: feesStatus })} className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Subscribers by Grade (Full Width) */}
                    <div className="md:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">كشوفات المشتركين في الباصات بالصف</h2>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            <TransportSelect
                                value={gradeSectionId}
                                onChange={(val) => { setGradeSectionId(val); setGradeGradeId(''); setGradeDivisionId(''); }}
                                options={[{ value: '', label: 'جميع المراحل' }, ...sections.map((sec) => ({ value: String(sec.id), label: sec.name }))]}
                                placeholder="جميع المراحل"
                            />
                            <TransportSelect
                                value={gradeGradeId}
                                onChange={(val) => { setGradeGradeId(val); setGradeDivisionId(''); }}
                                options={[{ value: '', label: 'جميع الصفوف' }, ...filteredGrades.map((g) => ({ value: String(g.id), label: g.name }))]}
                                placeholder="جميع الصفوف"
                            />
                            <TransportSelect
                                value={gradeDivisionId}
                                onChange={(val) => setGradeDivisionId(val)}
                                options={[{ value: '', label: 'جميع الشعب' }, ...filteredDivisions.map((d) => ({ value: String(d.id), label: d.name }))]}
                                placeholder="جميع الشعب"
                            />
                            <TransportSelect
                                value={gradeRouteId}
                                onChange={(val) => setGradeRouteId(val)}
                                options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: String(r.id), label: r.name }))]}
                                placeholder="جميع المسارات"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <a
                                href={route('transport.reports.subscribers-by-grade.pdf', {
                                    branch_id: branchId,
                                    section_id: gradeSectionId || undefined,
                                    grade_id: gradeGradeId || undefined,
                                    division_id: gradeDivisionId || undefined,
                                    route_id: gradeRouteId || undefined,
                                })}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                            >
                                <Printer size={14} /> PDF
                            </a>
                            <a
                                href={route('transport.reports.subscribers-by-grade.csv', {
                                    branch_id: branchId,
                                    section_id: gradeSectionId || undefined,
                                    grade_id: gradeGradeId || undefined,
                                    division_id: gradeDivisionId || undefined,
                                    route_id: gradeRouteId || undefined,
                                })}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Detailed Subscribers Report (Full Width) */}
                    <div className="md:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <div>
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white">كشوفات المشتركين بالباصات تفصيلي</h2>
                            <p className="text-xs text-slate-500 mt-0.5">يشمل بيانات الطالب، ولي الأمر وهاتفه، السائق والمشرف، المحطات بأوقاتها، المقعد، الرسوم، التواريخ والملاحظات (PDF أفقي)</p>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            <TransportSelect
                                value={detRouteId}
                                onChange={(val) => setDetRouteId(val)}
                                options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: String(r.id), label: r.name }))]}
                                placeholder="جميع المسارات"
                            />
                            <TransportSelect
                                value={detVehicleId}
                                onChange={(val) => setDetVehicleId(val)}
                                options={[
                                    { value: '', label: 'جميع الحافلات' },
                                    ...vehicles.map((v) => ({
                                        value: String(v.id),
                                        label: `${v.bus_number || v.school_bus_number}${v.plate_number ? ` — ${v.plate_number}` : ''}`,
                                    })),
                                ]}
                                placeholder="جميع الحافلات"
                            />
                            <TransportSelect
                                value={detDirection}
                                onChange={(val) => setDetDirection(val)}
                                options={[
                                    { value: '', label: 'جميع الاتجاهات' },
                                    { value: 'round_trip', label: 'ذهاب وعودة' },
                                    { value: 'pickup_only', label: 'ذهاب فقط' },
                                    { value: 'dropoff_only', label: 'عودة فقط' },
                                ]}
                                placeholder="جميع الاتجاهات"
                            />
                            <TransportSelect
                                value={detStatus}
                                onChange={(val) => setDetStatus(val)}
                                options={[
                                    { value: 'active', label: 'النشطة فقط' },
                                    { value: 'all', label: 'جميع الحالات' },
                                    { value: 'suspended', label: 'المعلقة فقط' },
                                    { value: 'cancelled', label: 'الملغاة فقط' },
                                ]}
                                placeholder="النشطة فقط"
                            />
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <TransportSelect
                                value={detSectionId}
                                onChange={(val) => { setDetSectionId(val); setDetGradeId(''); setDetDivisionId(''); }}
                                options={[{ value: '', label: 'جميع المراحل' }, ...sections.map((sec) => ({ value: String(sec.id), label: sec.name }))]}
                                placeholder="جميع المراحل"
                            />
                            <TransportSelect
                                value={detGradeId}
                                onChange={(val) => { setDetGradeId(val); setDetDivisionId(''); }}
                                options={[{ value: '', label: 'جميع الصفوف' }, ...detFilteredGrades.map((g) => ({ value: String(g.id), label: g.name }))]}
                                placeholder="جميع الصفوف"
                            />
                            <TransportSelect
                                value={detDivisionId}
                                onChange={(val) => setDetDivisionId(val)}
                                options={[{ value: '', label: 'جميع الشعب' }, ...detFilteredDivisions.map((d) => ({ value: String(d.id), label: d.name }))]}
                                placeholder="جميع الشعب"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <a
                                href={route('transport.reports.subscribers-detailed.pdf', {
                                    branch_id: branchId,
                                    route_id: detRouteId || undefined,
                                    vehicle_id: detVehicleId || undefined,
                                    section_id: detSectionId || undefined,
                                    grade_id: detGradeId || undefined,
                                    division_id: detDivisionId || undefined,
                                    direction: detDirection || undefined,
                                    status: detStatus,
                                })}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                            >
                                <Printer size={14} /> PDF تفصيلي
                            </a>
                            <a
                                href={route('transport.reports.subscribers-detailed.csv', {
                                    branch_id: branchId,
                                    route_id: detRouteId || undefined,
                                    vehicle_id: detVehicleId || undefined,
                                    section_id: detSectionId || undefined,
                                    grade_id: detGradeId || undefined,
                                    division_id: detDivisionId || undefined,
                                    direction: detDirection || undefined,
                                    status: detStatus,
                                })}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Unassigned Students with Transport Fees (Full Width) */}
                    <div className="md:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <div>
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white">طلاب غير موزعين وعليهم رسوم مواصلات</h2>
                            <p className="text-xs text-slate-500 mt-0.5">يعرض الطلاب غير المسجلين على أي باص نشط ولديهم علامة نقل في ملف الطالب أو فاتورة رسوم مواصلات في المالية</p>
                        </div>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            <TransportSelect
                                value={unassignedSectionId}
                                onChange={(val) => { setUnassignedSectionId(val); setUnassignedGradeId(''); setUnassignedDivisionId(''); }}
                                options={[{ value: '', label: 'جميع المراحل' }, ...sections.map((sec) => ({ value: String(sec.id), label: sec.name }))]}
                                placeholder="جميع المراحل"
                            />
                            <TransportSelect
                                value={unassignedGradeId}
                                onChange={(val) => { setUnassignedGradeId(val); setUnassignedDivisionId(''); }}
                                options={[{ value: '', label: 'جميع الصفوف' }, ...unassignedFilteredGrades.map((g) => ({ value: String(g.id), label: g.name }))]}
                                placeholder="جميع الصفوف"
                            />
                            <TransportSelect
                                value={unassignedDivisionId}
                                onChange={(val) => setUnassignedDivisionId(val)}
                                options={[{ value: '', label: 'جميع الشعب' }, ...unassignedFilteredDivisions.map((d) => ({ value: String(d.id), label: d.name }))]}
                                placeholder="جميع الشعب"
                            />
                            <TransportSelect
                                value={unassignedFeeMode}
                                onChange={(val) => setUnassignedFeeMode(val)}
                                options={[
                                    { value: 'all', label: 'الكل (علامة نقل أو فاتورة)' },
                                    { value: 'billed_only', label: 'عليهم رسوم مفوترة فقط' },
                                    { value: 'flag_only', label: 'علامة نقل بدون فاتورة' },
                                ]}
                                placeholder="الكل"
                            />
                        </div>
                        <div className="flex items-center gap-2">
                            <a
                                href={route('transport.reports.unassigned-fees.pdf', {
                                    branch_id: branchId,
                                    section_id: unassignedSectionId || undefined,
                                    grade_id: unassignedGradeId || undefined,
                                    division_id: unassignedDivisionId || undefined,
                                    fee_mode: unassignedFeeMode,
                                })}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                            >
                                <Printer size={14} /> PDF
                            </a>
                            <a
                                href={route('transport.reports.unassigned-fees.csv', {
                                    branch_id: branchId,
                                    section_id: unassignedSectionId || undefined,
                                    grade_id: unassignedGradeId || undefined,
                                    division_id: unassignedDivisionId || undefined,
                                    fee_mode: unassignedFeeMode,
                                })}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                <FileSpreadsheet size={14} /> Excel / CSV
                            </a>
                        </div>
                    </div>

                    {/* Trip Attendance (Full Width) */}
                    <div className="md:col-span-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 space-y-3">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">كشف الحضور والانصراف للمشتركين في الباصات</h2>
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2">
                            <input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="px-2.5 py-1.5 text-xs rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                            <input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="px-2.5 py-1.5 text-xs rounded-md border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800" />
                            <TransportSelect
                                value={attendanceRouteId}
                                onChange={(val) => setAttendanceRouteId(val)}
                                options={[{ value: '', label: 'جميع المسارات' }, ...routes.map((r) => ({ value: String(r.id), label: r.name }))]}
                                placeholder="جميع المسارات"
                            />
                            <TransportSelect
                                value={attendancePeriod}
                                onChange={(val) => setAttendancePeriod(val)}
                                options={[
                                    { value: '', label: 'جميع الفترات' },
                                    { value: 'morning', label: 'صباحي' },
                                    { value: 'evening', label: 'مسائي' },
                                ]}
                                placeholder="جميع الفترات"
                            />
                            <TransportSelect
                                value={attendanceStatus}
                                onChange={(val) => setAttendanceStatus(val)}
                                options={[
                                    { value: '', label: 'جميع الحالات' },
                                    { value: 'dropped_off', label: 'نزل بأمان' },
                                    { value: 'boarded', label: 'صعد الحافلة' },
                                    { value: 'absent', label: 'غائب' },
                                    { value: 'pending', label: 'انتظار' },
                                ]}
                                placeholder="جميع الحالات"
                            />
                        </div>
                        {invalidDateRange && (
                            <div className="flex items-center gap-1.5 text-xs font-semibold text-rose-600">
                                <AlertCircle size={14} />
                                تاريخ البداية يجب أن يكون قبل أو مساوياً لتاريخ النهاية.
                            </div>
                        )}
                        <div className="flex flex-wrap items-center gap-2">
                            <a
                                href={route('transport.reports.trip-attendance.pdf', {
                                    branch_id: branchId,
                                    date_from: dateFrom || undefined,
                                    date_to: dateTo || undefined,
                                    route_id: attendanceRouteId || undefined,
                                    period: attendancePeriod || undefined,
                                    status: attendanceStatus || undefined,
                                })}
                                target="_blank"
                                rel="noreferrer"
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors ${invalidDateRange ? 'pointer-events-none opacity-50' : ''}`}
                            >
                                <Printer size={14} /> طباعة كشف الفترة PDF
                            </a>
                            <a
                                href={route('transport.reports.trip-attendance.csv', {
                                    branch_id: branchId,
                                    date_from: dateFrom || undefined,
                                    date_to: dateTo || undefined,
                                    route_id: attendanceRouteId || undefined,
                                    period: attendancePeriod || undefined,
                                    status: attendanceStatus || undefined,
                                })}
                                className={`inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md border border-slate-300 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors ${invalidDateRange ? 'pointer-events-none opacity-50' : ''}`}
                            >
                                <FileSpreadsheet size={14} /> تصدير الفترة CSV
                            </a>
                            <TransportSelect
                                className="flex-1 min-w-[220px]"
                                value={tripId}
                                onChange={(val) => setTripId(val)}
                                options={[
                                    { value: '', label: 'اختر رحلة لطباعة PDF...' },
                                    ...trips.map((t) => ({
                                        value: String(t.id),
                                        label: `${String(t.trip_date).slice(0, 10)} — ${t.route?.name} (${t.period === 'morning' ? 'صباحي' : 'مسائي'})`,
                                    })),
                                ]}
                                placeholder="اختر رحلة لطباعة PDF..."
                            />
                            {tripId && (
                                <a href={route('transport.reports.trip.pdf', tripId)} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-md bg-primary-600 text-white hover:bg-primary-700 transition-colors">
                                    <Printer size={14} /> PDF للرحلة
                                </a>
                            )}
                        </div>
                    </div>
                </div>

                {/* Quick Occupancy Preview Table */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">
                    <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700/80 flex items-center justify-between">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white">معاينة سريعة لإشغال المسارات</h2>
                        <span className="text-xs text-slate-500 tabular-nums">{routes.length} مسار</span>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm text-right">
                            <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700/80">
                                <tr>
                                    <th className="px-4 py-2.5 font-semibold">المسار</th>
                                    <th className="px-4 py-2.5 font-semibold">المنطقة</th>
                                    <th className="px-4 py-2.5 font-semibold">الحافلة / السائق</th>
                                    <th className="px-4 py-2.5 font-semibold">المشتركون / السعة</th>
                                    <th className="px-4 py-2.5 font-semibold">نسبة الإشغال</th>
                                    <th className="px-4 py-2.5 font-semibold text-left">طباعة</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                {routes.length === 0 ? (
                                    <tr><td colSpan={6} className="px-4 py-8 text-center text-slate-400">لا توجد مسارات في هذا الفرع للسنة الدراسية الحالية</td></tr>
                                ) : routes.map((r) => {
                                    const cap = Number(r.vehicle?.capacity || 0);
                                    const sub = Number(r.active_subscriptions_count || 0);
                                    const pct = cap > 0 ? Math.min(100, Math.round((sub / cap) * 1000) / 10) : 0;
                                    const barClass = pct >= 100 ? 'bg-rose-600' : pct >= 90 ? 'bg-amber-500' : 'bg-emerald-600';
                                    return (
                                        <tr key={r.id} className="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                                            <td className="px-4 py-2.5 font-bold">{r.name}</td>
                                            <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-400">{r.zone?.name || '—'}</td>
                                            <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-400">
                                                <div className="tabular-nums font-medium">{r.vehicle?.bus_number || r.vehicle?.school_bus_number || '—'}</div>
                                                <div>{r.driver?.employee?.user?.name || '—'}</div>
                                            </td>
                                            <td className="px-4 py-2.5 tabular-nums text-xs font-semibold">{sub} / {cap || '—'}</td>
                                            <td className="px-4 py-2.5 min-w-[140px]">
                                                <div className="flex items-center gap-2">
                                                    <div className="flex-1 h-2 bg-slate-100 dark:bg-slate-800 rounded overflow-hidden">
                                                        <div className={`h-full rounded ${barClass}`} style={{ width: `${pct}%` }} />
                                                    </div>
                                                    <span className="text-xs font-semibold tabular-nums w-11 text-left">{pct}%</span>
                                                </div>
                                            </td>
                                            <td className="px-4 py-2.5 text-left">
                                                <a
                                                    href={route('transport.reports.roster.pdf', { branch_id: branchId, route_id: r.id })}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold rounded-md border border-slate-200 dark:border-slate-700 hover:text-primary-600 transition-colors"
                                                >
                                                    <Printer size={13} /> كشف PDF
                                                </a>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
