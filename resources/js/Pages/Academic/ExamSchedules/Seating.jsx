import React, { useMemo, useState, useEffect } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import SelectInput from '@/Components/SelectInput';
import {
    Users, Shuffle, Copy, Printer, FileText, DoorOpen, Palette,
    ArrowRight, Check, Edit3, X, Search, RotateCcw, AlertCircle,
    CheckCircle2, Building2, Tag, ChevronRight, ChevronLeft, Layers,
} from 'lucide-react';

const PRESET_COLORS = ['#1e5e3a', '#1d4ed8', '#7c2d12', '#6d28d9', '#0f766e', '#b45309', '#be123c', '#334155'];
const PAGE_SIZE = 30;

export default function ExamSeating({
    examSchedule,
    halls = [],
    assignments = [],
    hallSummary = [],
    yearSemesters = [],
    divisions = [],
    scheduleDivIds = [],
    suggestedStartNumber = 101,
    schoolMeta = {},
}) {
    const [activeTab, setActiveTab] = useState(assignments.length > 0 ? 'overview' : 'generate');
    const [selectedHallFilter, setSelectedHallFilter] = useState('all');
    const [selectedDivisionFilter, setSelectedDivisionFilter] = useState('all');
    const [searchQuery, setSearchQuery] = useState('');
    const [currentPage, setCurrentPage] = useState(1);
    const [editingSeat, setEditingSeat] = useState(null);

    const genForm = useForm({
        hall_ids: halls.map((h) => h.id),
        division_ids: scheduleDivIds,
        strategy: 'interleaved_grades',
        start_number: suggestedStartNumber,
        prefix: '',
        padding: 0,
        save_as_semester_default: false,
    });

    const editSeatForm = useForm({
        hall_id: '',
        seat_number: '',
    });

    const copyForm = useForm({
        source_semester_id: examSchedule.period?.semester_id || '',
    });

    const theme = examSchedule.card_theme || {};
    const themeForm = useForm({
        primary_color: theme.primary_color || '#1e5e3a',
        accent_color: theme.accent_color || '#0f766e',
        color_by: theme.color_by || 'fixed',
        cards_per_page: Number(theme.cards_per_page || 6),
        show_timetable: theme.show_timetable ?? true,
        show_photo: theme.show_photo ?? false,
        instructions: theme.instructions || 'يرجى إحضار بطاقة الجلوس والحضور قبل بدء الاختبار بـ 15 دقيقة.',
    });

    // Reset table page whenever filters change
    useEffect(() => {
        setCurrentPage(1);
    }, [selectedHallFilter, selectedDivisionFilter, searchQuery]);

    // ── Aggregated KPI Metrics ──
    const manualOverridesCount = useMemo(
        () => assignments.filter((a) => Boolean(a.is_manual_override)).length,
        [assignments]
    );
    const mixedHallsCount = useMemo(
        () => hallSummary.filter((hs) => Boolean(hs.is_mixed)).length,
        [hallSummary]
    );
    const totalUsedCapacity = useMemo(
        () => hallSummary.reduce((sum, hs) => sum + Number(hs.capacity || 0), 0),
        [hallSummary]
    );
    const occupancyPct = totalUsedCapacity > 0
        ? Math.min(100, Math.round((assignments.length / totalUsedCapacity) * 100))
        : 0;
    const overallRange = useMemo(() => {
        if (assignments.length === 0) return '—';
        const first = assignments[0]?.seat_number;
        const last = assignments[assignments.length - 1]?.seat_number;
        return first && last ? `${first} — ${last}` : '—';
    }, [assignments]);

    // ── Available Divisions inside current assignments ──
    const assignedDivisionOptions = useMemo(() => {
        const map = new Map();
        assignments.forEach((a) => {
            const divId = a.enrollment?.division_id;
            if (!divId) return;
            if (!map.has(divId)) {
                const label = `${a.enrollment?.division?.grade?.name || ''} — ${a.enrollment?.division?.name || ''}`.trim();
                map.set(divId, { value: String(divId), label, count: 0 });
            }
            map.get(divId).count += 1;
        });
        return Array.from(map.values()).map((d) => ({
            value: d.value,
            label: `${d.label} (${d.count})`,
        }));
    }, [assignments]);

    // ── Filtered & Paginated Assignments ──
    const visibleAssignments = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return assignments.filter((a) => {
            if (selectedHallFilter !== 'all' && String(a.hall_id) !== String(selectedHallFilter)) {
                return false;
            }
            if (selectedDivisionFilter !== 'all' && String(a.enrollment?.division_id) !== String(selectedDivisionFilter)) {
                return false;
            }
            if (q) {
                const name = String(a.enrollment?.student?.user?.name || '').toLowerCase();
                const seat = String(a.seat_number || '').toLowerCase();
                const hall = String(a.hall?.name || '').toLowerCase();
                if (!name.includes(q) && !seat.includes(q) && !hall.includes(q)) {
                    return false;
                }
            }
            return true;
        });
    }, [assignments, selectedHallFilter, selectedDivisionFilter, searchQuery]);

    const totalPages = Math.max(1, Math.ceil(visibleAssignments.length / PAGE_SIZE));
    const safePage = Math.min(currentPage, totalPages);
    const paginatedAssignments = useMemo(() => {
        const start = (safePage - 1) * PAGE_SIZE;
        return visibleAssignments.slice(start, start + PAGE_SIZE);
    }, [visibleAssignments, safePage]);

    const hasActiveFilters = selectedHallFilter !== 'all' || selectedDivisionFilter !== 'all' || searchQuery.trim() !== '';

    // ── Live Print Scope Label & URL Helpers ──
    const selectedHallObj = hallSummary.find((hs) => String(hs.hall_id) === String(selectedHallFilter));
    const selectedDivObj = assignedDivisionOptions.find((d) => d.value === String(selectedDivisionFilter));
    const printScopeLabel = useMemo(() => {
        const parts = [];
        if (selectedHallObj) parts.push(`قاعة: ${selectedHallObj.hall_name}`);
        if (selectedDivObj) parts.push(`شعبة: ${selectedDivObj.label.replace(/\s*\(\d+\)$/, '')}`);
        return parts.length > 0 ? parts.join(' • ') : 'جميع القاعات والشعب';
    }, [selectedHallObj, selectedDivObj]);

    const buildPrintParams = (extra = {}) => ({
        examSchedule: examSchedule.id,
        ...extra,
        ...(selectedHallFilter !== 'all' ? { hall_id: selectedHallFilter } : {}),
        ...(selectedDivisionFilter !== 'all' && extra.mode !== 'door' ? { division_id: selectedDivisionFilter } : {}),
    });

    // ── Live Capacity & Seat Number Format Preview (Tab 2) ──
    const toggleHall = (id) => {
        const next = genForm.data.hall_ids.includes(id)
            ? genForm.data.hall_ids.filter((x) => x !== id)
            : [...genForm.data.hall_ids, id];
        genForm.setData('hall_ids', next);
    };

    const selectedCap = halls
        .filter((h) => genForm.data.hall_ids.includes(h.id))
        .reduce((sum, h) => sum + Number(h.effective_capacity || h.capacity || 0), 0);

    const targetStudentsCount = useMemo(() => {
        const ids = genForm.data.division_ids.length > 0 ? genForm.data.division_ids : scheduleDivIds;
        return divisions
            .filter((d) => ids.includes(d.id))
            .reduce((sum, d) => sum + Number(d.students_count || 0), 0);
    }, [genForm.data.division_ids, scheduleDivIds, divisions]);

    const capacityDiff = selectedCap - targetStudentsCount;
    const hasCapacityShortage = targetStudentsCount > 0 && selectedCap < targetStudentsCount;

    const previewSeatNumbers = useMemo(() => {
        const start = Math.max(1, Number(genForm.data.start_number) || 1);
        const pad = Math.max(0, Math.min(6, Number(genForm.data.padding) || 0));
        const prefix = String(genForm.data.prefix || '').trim();
        return [0, 1, 2].map((offset) => {
            const raw = String(start + offset);
            return `${prefix}${pad > 0 ? raw.padStart(pad, '0') : raw}`;
        });
    }, [genForm.data.start_number, genForm.data.padding, genForm.data.prefix]);

    // ── Edit Seat Modal Helpers ──
    const openEditSeat = (a) => {
        setEditingSeat(a);
        editSeatForm.setData({
            hall_id: a.hall_id,
            seat_number: a.seat_number,
        });
        editSeatForm.clearErrors();
    };

    const submitEditSeat = (e) => {
        e.preventDefault();
        if (!editingSeat) return;
        editSeatForm.patch(
            route('academic.exam-schedules.seating.update', {
                examSchedule: examSchedule.id,
                assignment: editingSeat.id,
            }),
            {
                preserveScroll: true,
                onSuccess: () => setEditingSeat(null),
            }
        );
    };

    const hallAssignedMap = useMemo(() => {
        const m = {};
        hallSummary.forEach((hs) => { m[hs.hall_id] = hs.assigned_count; });
        return m;
    }, [hallSummary]);

    // ── Live Card Preview Data (Tab 3) ──
    const sampleAssignment = assignments[0] || null;
    const previewColor = useMemo(() => {
        if (themeForm.data.color_by === 'grade' && sampleAssignment) {
            const gid = Number(sampleAssignment.enrollment?.division?.grade_id || 0);
            return PRESET_COLORS[gid % PRESET_COLORS.length];
        }
        if (themeForm.data.color_by === 'hall' && sampleAssignment) {
            const hid = Number(sampleAssignment.hall_id || 0);
            return PRESET_COLORS[hid % PRESET_COLORS.length];
        }
        return themeForm.data.primary_color || '#1e5e3a';
    }, [themeForm.data.color_by, themeForm.data.primary_color, sampleAssignment]);

    const sampleItems = useMemo(() => {
        const items = (examSchedule.items || []).slice(0, Number(themeForm.data.cards_per_page) === 8 ? 4 : 6);
        if (items.length > 0) {
            return items.map((it) => ({
                subject: it.subject?.name || 'مادة',
                date: it.exam_date ? String(it.exam_date).slice(5, 10) : '',
                time: it.start_time ? String(it.start_time).slice(0, 5) : '',
            }));
        }
        return [
            { subject: 'الرياضيات', date: '05-12', time: '08:00' },
            { subject: 'اللغة العربية', date: '05-13', time: '08:00' },
            { subject: 'العلوم', date: '05-14', time: '08:00' },
            { subject: 'اللغة الإنجليزية', date: '05-15', time: '08:00' },
        ];
    }, [examSchedule.items, themeForm.data.cards_per_page]);

    const canPrint = assignments.length > 0;

    return (
        <AdminLayout activeMenu="جداول الاختبارات">
            <Head title={`توزيع الطلاب وأرقام الجلوس - ${examSchedule.title}`} />

            <div className="space-y-4">
                {/* ── Page Header & Smart Print Toolbar ── */}
                <div className="erp-page-header flex flex-col gap-3">
                    <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <div className="erp-page-header-icon">
                                <Users className="w-5 h-5" />
                            </div>
                            <div>
                                <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400 mb-0.5">
                                    <Link href={route('academic.exam-schedules.show', examSchedule.id)} className="hover:text-emerald-700 inline-flex items-center gap-1 font-medium">
                                        <ArrowRight className="w-3.5 h-3.5" />
                                        العودة لباني الجدول
                                    </Link>
                                </div>
                                <h1 className="text-lg font-bold text-slate-900 dark:text-white">
                                    توزيع الطلاب وأرقام الجلوس — {examSchedule.title}
                                </h1>
                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    {[
                                        examSchedule.period?.semester?.academic_year?.name,
                                        examSchedule.period?.semester?.name,
                                        examSchedule.period?.month_name,
                                    ].filter(Boolean).join(' • ')}
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-col sm:items-end gap-1.5">
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                                <Layers className="w-3 h-3" />
                                نطاق الطباعة: {printScopeLabel}
                            </span>
                            <div className="flex flex-wrap items-center gap-2">
                                <a
                                    href={canPrint ? route('academic.exam-schedules.print-seat-cards', buildPrintParams()) : undefined}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-disabled={!canPrint}
                                    className={`erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-3 py-1.5 text-xs font-semibold inline-flex items-center gap-1.5 transition-colors ${!canPrint ? 'opacity-50 pointer-events-none' : ''}`}
                                >
                                    <Printer className="w-3.5 h-3.5" />
                                    بطاقات الجلوس (PDF)
                                </a>
                                <a
                                    href={canPrint ? route('academic.exam-schedules.print-hall-roster', buildPrintParams({ mode: 'roster' })) : undefined}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-disabled={!canPrint}
                                    className={`erp-btn bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 px-3 py-1.5 text-xs font-semibold inline-flex items-center gap-1.5 transition-colors ${!canPrint ? 'opacity-50 pointer-events-none' : ''}`}
                                >
                                    <FileText className="w-3.5 h-3.5" />
                                    كشف المناداة (PDF)
                                </a>
                                <a
                                    href={canPrint ? route('academic.exam-schedules.print-hall-roster', buildPrintParams({ mode: 'door' })) : undefined}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-disabled={!canPrint}
                                    className={`erp-btn bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 px-3 py-1.5 text-xs font-semibold inline-flex items-center gap-1.5 transition-colors ${!canPrint ? 'opacity-50 pointer-events-none' : ''}`}
                                >
                                    <DoorOpen className="w-3.5 h-3.5" />
                                    ملصقات الأبواب (PDF)
                                </a>
                                <a
                                    href={canPrint ? route('academic.exam-schedules.print-hall-roster', buildPrintParams({ mode: 'desk' })) : undefined}
                                    target="_blank"
                                    rel="noreferrer"
                                    aria-disabled={!canPrint}
                                    className={`erp-btn bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 px-3 py-1.5 text-xs font-semibold inline-flex items-center gap-1.5 transition-colors ${!canPrint ? 'opacity-50 pointer-events-none' : ''}`}
                                >
                                    <Tag className="w-3.5 h-3.5" />
                                    ملصقات الطاولات (PDF)
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                {/* ── KPI Summary Strip (4 flat cards) ── */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs font-medium text-slate-500 dark:text-slate-400">إجمالي الطلاب الموزعين</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{assignments.length}</div>
                        <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
                            {manualOverridesCount > 0 ? `منهم ${manualOverridesCount} تعديل يدوي` : 'توزيع تلقائي موحد'}
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs font-medium text-slate-500 dark:text-slate-400">القاعات المستخدمة</div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{hallSummary.length}</div>
                        <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
                            {mixedHallsCount > 0 ? `${mixedHallsCount} قاعة مشتركة بين الصفوف` : `من أصل ${halls.length} قاعة نشطة`}
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="flex items-center justify-between">
                            <span className="text-xs font-medium text-slate-500 dark:text-slate-400">نسبة إشغال القاعات</span>
                            <span className="text-xs font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{occupancyPct}%</span>
                        </div>
                        <div className="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">
                            {assignments.length} <span className="text-sm font-semibold text-slate-400">/ {totalUsedCapacity || 0}</span>
                        </div>
                        <div className="w-full h-1.5 bg-slate-100 dark:bg-slate-800 rounded mt-2 overflow-hidden">
                            <div
                                className={`h-full transition-colors ${occupancyPct >= 95 ? 'bg-amber-500' : 'bg-emerald-600'}`}
                                style={{ width: `${occupancyPct}%` }}
                            />
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-3.5">
                        <div className="text-xs font-medium text-slate-500 dark:text-slate-400">نطاق أرقام الجلوس</div>
                        <div className="text-xl font-bold text-emerald-700 dark:text-emerald-400 mt-1.5 tabular-nums" dir="ltr" style={{ textAlign: 'right' }}>
                            {overallRange}
                        </div>
                        <div className="text-[11px] text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
                            الرقم التالي المتاح: {suggestedStartNumber}
                        </div>
                    </div>
                </div>

                {/* ── Navigation Tabs ── */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-1 flex flex-wrap gap-1">
                    {[
                        { id: 'overview', label: `القاعات والطلاب الموزَّعون (${assignments.length})`, icon: Users },
                        { id: 'generate', label: 'توليد التوزيع ونسخ الفصل', icon: Shuffle },
                        { id: 'theme', label: 'تصميم البطاقة ومعاينتها', icon: Palette },
                    ].map((tab) => {
                        const Icon = tab.icon;
                        const active = activeTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                onClick={() => setActiveTab(tab.id)}
                                className={`px-3.5 py-2 rounded-md text-xs font-bold inline-flex items-center gap-1.5 transition-colors border ${
                                    active
                                        ? 'bg-emerald-700 text-white border-emerald-700'
                                        : 'bg-transparent text-slate-600 dark:text-slate-300 border-transparent hover:bg-slate-100 dark:hover:bg-slate-800'
                                }`}
                            >
                                <Icon className="w-3.5 h-3.5" />
                                {tab.label}
                            </button>
                        );
                    })}
                </div>

                {/* ════════════════════════════════════════════════════════════════
                    TAB 1: HALLS OVERVIEW & ASSIGNED STUDENTS TABLE
                ════════════════════════════════════════════════════════════════ */}
                {activeTab === 'overview' && (
                    <div className="space-y-4">
                        {hallSummary.length > 0 && (
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                {hallSummary.map((hs) => {
                                    const isSelected = String(selectedHallFilter) === String(hs.hall_id);
                                    const hallPct = hs.capacity > 0 ? Math.min(100, Math.round((hs.assigned_count / hs.capacity) * 100)) : 0;
                                    const loc = [hs.building, hs.floor].filter(Boolean).join(' — ');
                                    return (
                                        <div
                                            key={hs.hall_id}
                                            role="button"
                                            tabIndex={0}
                                            onClick={() => setSelectedHallFilter(isSelected ? 'all' : String(hs.hall_id))}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' || e.key === ' ') {
                                                    e.preventDefault();
                                                    setSelectedHallFilter(isSelected ? 'all' : String(hs.hall_id));
                                                }
                                            }}
                                            className={`bg-white dark:bg-slate-900 rounded-lg p-4 border transition-colors cursor-pointer flex flex-col justify-between gap-3 ${
                                                isSelected
                                                    ? 'border-emerald-600 ring-1 ring-emerald-600/20 dark:border-emerald-500'
                                                    : 'border-slate-200 dark:border-slate-700/80 hover:border-slate-300 dark:hover:border-slate-600'
                                            }`}
                                        >
                                            <div className="space-y-2.5">
                                                <div className="flex items-start justify-between gap-2">
                                                    <div>
                                                        <h3 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                                                            <Building2 className="w-3.5 h-3.5 text-slate-400" />
                                                            {hs.hall_name}
                                                        </h3>
                                                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                                                            {loc ? `${loc} • ` : ''}من {hs.first_seat} إلى {hs.last_seat}
                                                        </p>
                                                    </div>
                                                    <span className={`px-2 py-0.5 rounded text-[11px] font-bold tabular-nums border ${
                                                        isSelected
                                                            ? 'bg-emerald-700 text-white border-emerald-700'
                                                            : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/70'
                                                    }`}>
                                                        {hs.assigned_count} / {hs.capacity} ({hallPct}%)
                                                    </span>
                                                </div>

                                                <div className="w-full h-1.5 bg-slate-100 dark:bg-slate-800 rounded overflow-hidden">
                                                    <div
                                                        className={`h-full ${hallPct >= 100 ? 'bg-amber-500' : 'bg-emerald-600'}`}
                                                        style={{ width: `${hallPct}%` }}
                                                    />
                                                </div>

                                                <div className="flex flex-wrap gap-1.5">
                                                    {(hs.grades_breakdown || []).map((g, i) => (
                                                        <span key={i} className="px-2 py-0.5 rounded text-[11px] font-semibold bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700 tabular-nums">
                                                            {g.grade_name}: {g.count}
                                                        </span>
                                                    ))}
                                                    {hs.is_mixed && (
                                                        <span className="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800/70">
                                                            قاعة مشتركة
                                                        </span>
                                                    )}
                                                </div>
                                            </div>

                                            {/* Quick Per-Hall Print Strip */}
                                            <div className="pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-1.5" onClick={(e) => e.stopPropagation()}>
                                                <span className="text-[10px] font-semibold text-slate-400">طباعة هذه القاعة:</span>
                                                <div className="flex items-center gap-1">
                                                    <a
                                                        href={route('academic.exam-schedules.print-seat-cards', { examSchedule: examSchedule.id, hall_id: hs.hall_id })}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="px-2 py-1 rounded border border-slate-200 dark:border-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-300 hover:bg-emerald-50 hover:text-emerald-700 hover:border-emerald-200 dark:hover:bg-emerald-950/30 transition-colors"
                                                    >
                                                        بطاقات
                                                    </a>
                                                    <a
                                                        href={route('academic.exam-schedules.print-hall-roster', { examSchedule: examSchedule.id, hall_id: hs.hall_id, mode: 'roster' })}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="px-2 py-1 rounded border border-slate-200 dark:border-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                                    >
                                                        مناداة
                                                    </a>
                                                    <a
                                                        href={route('academic.exam-schedules.print-hall-roster', { examSchedule: examSchedule.id, hall_id: hs.hall_id, mode: 'door' })}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="px-2 py-1 rounded border border-slate-200 dark:border-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                                    >
                                                        باب
                                                    </a>
                                                    <a
                                                        href={route('academic.exam-schedules.print-hall-roster', { examSchedule: examSchedule.id, hall_id: hs.hall_id, mode: 'desk' })}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="px-2 py-1 rounded border border-slate-200 dark:border-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                                    >
                                                        طاولات
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        )}

                        {/* Assigned Students Table */}
                        <div className="erp-card overflow-hidden">
                            <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                                <h3 className="text-sm font-bold text-slate-900 dark:text-white tabular-nums shrink-0">
                                    الطلاب الموزَّعون ({visibleAssignments.length}{visibleAssignments.length !== assignments.length ? ` من ${assignments.length}` : ''})
                                </h3>
                                <div className="flex flex-wrap items-center gap-2">
                                    <div className="relative w-full sm:w-56">
                                        <Search className="w-3.5 h-3.5 text-slate-400 absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                                        <input
                                            type="text"
                                            value={searchQuery}
                                            onChange={(e) => setSearchQuery(e.target.value)}
                                            placeholder="بحث بالاسم أو رقم الجلوس..."
                                            className="erp-input w-full pr-8 pl-2 py-1.5 text-xs"
                                        />
                                    </div>
                                    <div className="w-44">
                                        <SelectInput
                                            value={selectedHallFilter}
                                            onChange={(val) => setSelectedHallFilter(val || 'all')}
                                            options={[
                                                { value: 'all', label: 'جميع القاعات' },
                                                ...hallSummary.map((hs) => ({ value: String(hs.hall_id), label: `${hs.hall_name} (${hs.assigned_count})` })),
                                            ]}
                                            placeholder="جميع القاعات"
                                        />
                                    </div>
                                    <div className="w-48">
                                        <SelectInput
                                            value={selectedDivisionFilter}
                                            onChange={(val) => setSelectedDivisionFilter(val || 'all')}
                                            options={[
                                                { value: 'all', label: 'جميع الصفوف والشعب' },
                                                ...assignedDivisionOptions,
                                            ]}
                                            placeholder="جميع الصفوف والشعب"
                                        />
                                    </div>
                                    {hasActiveFilters && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setSelectedHallFilter('all');
                                                setSelectedDivisionFilter('all');
                                                setSearchQuery('');
                                            }}
                                            className="erp-btn border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 inline-flex items-center gap-1"
                                        >
                                            <RotateCcw className="w-3 h-3" />
                                            إعادة ضبط
                                        </button>
                                    )}
                                </div>
                            </div>

                            <div className="overflow-x-auto">
                                <table className="w-full text-right text-sm">
                                    <thead className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                                        <tr>
                                            <th className="px-4 py-2.5 font-semibold">رقم الجلوس</th>
                                            <th className="px-4 py-2.5 font-semibold">اسم الطالب</th>
                                            <th className="px-4 py-2.5 font-semibold">الصف والشعبة</th>
                                            <th className="px-4 py-2.5 font-semibold">القاعة والموقع</th>
                                            <th className="px-4 py-2.5 font-semibold text-center">المقعد</th>
                                            <th className="px-4 py-2.5 font-semibold text-center">تعديل</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200 dark:divide-slate-700/60 bg-white dark:bg-slate-900">
                                        {paginatedAssignments.map((a) => {
                                            const loc = [a.hall?.building, a.hall?.floor].filter(Boolean).join(' - ');
                                            return (
                                                <tr key={a.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                                                    <td className="px-4 py-2.5 whitespace-nowrap">
                                                        <div className="flex items-center gap-2">
                                                            <span className="font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{a.seat_number}</span>
                                                            {a.is_manual_override && (
                                                                <span className="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200 dark:border-amber-800/70">
                                                                    تعديل يدوي
                                                                </span>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2.5 font-semibold text-slate-900 dark:text-white">
                                                        {a.enrollment?.student?.user?.name || '—'}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-300">
                                                        {a.enrollment?.division?.grade?.name} — {a.enrollment?.division?.name}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-xs">
                                                        <span className="font-semibold text-slate-800 dark:text-slate-200">{a.hall?.name}</span>
                                                        {loc && <span className="text-slate-400 mr-1.5">({loc})</span>}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-center text-xs tabular-nums font-semibold text-slate-500">
                                                        #{a.seat_index}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-center">
                                                        <button
                                                            type="button"
                                                            onClick={() => openEditSeat(a)}
                                                            className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 transition-colors"
                                                            title="نقل قاعة أو تعديل رقم الجلوس"
                                                        >
                                                            <Edit3 className="w-3.5 h-3.5" />
                                                        </button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                        {paginatedAssignments.length === 0 && (
                                            <tr>
                                                <td colSpan={6} className="px-4 py-10 text-center">
                                                    {assignments.length === 0 ? (
                                                        <div className="space-y-2.5">
                                                            <p className="text-xs text-slate-500 dark:text-slate-400">
                                                                لم يتم توزيع الطلاب بعد لهذا الجدول.
                                                            </p>
                                                            <button
                                                                type="button"
                                                                onClick={() => setActiveTab('generate')}
                                                                className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-4 py-1.5 text-xs font-bold inline-flex items-center gap-1.5"
                                                            >
                                                                <Shuffle className="w-3.5 h-3.5" />
                                                                انتقل لتوليد التوزيع الآن
                                                            </button>
                                                        </div>
                                                    ) : (
                                                        <p className="text-xs text-slate-500">لا توجد نتائج مطابقة للفلاتر أو البحث الحالي.</p>
                                                    )}
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>

                            {totalPages > 1 && (
                                <div className="px-4 py-2.5 border-t border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 flex items-center justify-between text-xs">
                                    <span className="text-slate-500 tabular-nums">
                                        صفحة {safePage} من {totalPages}
                                    </span>
                                    <div className="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            disabled={safePage <= 1}
                                            onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
                                            className="erp-btn border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1 inline-flex items-center gap-1 disabled:opacity-40"
                                        >
                                            <ChevronRight className="w-3.5 h-3.5" />
                                            السابق
                                        </button>
                                        <button
                                            type="button"
                                            disabled={safePage >= totalPages}
                                            onClick={() => setCurrentPage((p) => Math.min(totalPages, p + 1))}
                                            className="erp-btn border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 py-1 inline-flex items-center gap-1 disabled:opacity-40"
                                        >
                                            التالي
                                            <ChevronLeft className="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                )}

                {/* ════════════════════════════════════════════════════════════════
                    TAB 2: GENERATE SEATING & COPY FROM SEMESTER
                ════════════════════════════════════════════════════════════════ */}
                {activeTab === 'generate' && (
                    <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                genForm.post(route('academic.exam-schedules.seating.generate', examSchedule.id), {
                                    onSuccess: () => setActiveTab('overview'),
                                });
                            }}
                            className="erp-card p-5 space-y-4 lg:col-span-2"
                        >
                            <div className="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                                <div>
                                    <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                        <Shuffle className="w-4 h-4 text-emerald-700" />
                                        توليد توزيع وأرقام جلوس جديدة
                                    </h2>
                                    <p className="text-[11px] text-slate-500 mt-0.5">يُعيد توزيع الطلاب المختارين على القاعات المحددة مع منع تكرار الأرقام عبر الفرع والفصل.</p>
                                </div>
                            </div>

                            {/* Halls multi-toggle with Select All / Clear */}
                            <div>
                                <div className="flex items-center justify-between mb-2">
                                    <label className="text-xs font-bold text-slate-800 dark:text-slate-200">
                                        القاعات المتاحة ({genForm.data.hall_ids.length} من {halls.length})
                                    </label>
                                    <div className="flex items-center gap-2 text-[11px]">
                                        <button
                                            type="button"
                                            onClick={() => genForm.setData('hall_ids', halls.map((h) => h.id))}
                                            className="font-semibold text-emerald-700 hover:underline"
                                        >
                                            تحديد الكل
                                        </button>
                                        <span className="text-slate-300">|</span>
                                        <button
                                            type="button"
                                            onClick={() => genForm.setData('hall_ids', [])}
                                            className="font-semibold text-slate-500 hover:underline"
                                        >
                                            إلغاء الكل
                                        </button>
                                    </div>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {halls.map((h) => {
                                        const active = genForm.data.hall_ids.includes(h.id);
                                        const cap = h.effective_capacity || h.capacity;
                                        return (
                                            <button
                                                key={h.id}
                                                type="button"
                                                onClick={() => toggleHall(h.id)}
                                                className={`px-3 py-1.5 rounded-md border text-xs font-semibold inline-flex items-center gap-1.5 transition-colors ${
                                                    active
                                                        ? 'bg-emerald-700 text-white border-emerald-700'
                                                        : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-slate-400'
                                                }`}
                                            >
                                                {active && <Check className="w-3.5 h-3.5" />}
                                                <span>{h.name}</span>
                                                <span className={`tabular-nums text-[11px] ${active ? 'text-emerald-100' : 'text-slate-400'}`}>
                                                    ({cap})
                                                </span>
                                            </button>
                                        );
                                    })}
                                </div>
                                {genForm.errors.hall_ids && <p className="text-xs text-rose-600 mt-1">{genForm.errors.hall_ids}</p>}
                            </div>

                            {/* Target Divisions */}
                            <div>
                                <label className="block text-xs font-bold text-slate-800 dark:text-slate-200 mb-1.5">
                                    الشعب المستهدفة بالتوزيع (افتراضياً شعب الجدول):
                                </label>
                                <SelectInput
                                    isMulti={true}
                                    value={genForm.data.division_ids}
                                    onChange={(vals) => genForm.setData('division_ids', Array.isArray(vals) ? vals : [])}
                                    options={divisions.map((d) => ({
                                        value: d.id,
                                        label: `${d.grade?.name || ''} — ${d.name} (${d.students_count ?? 0} طالب)`,
                                    }))}
                                    placeholder="اختر الشعب المستهدفة..."
                                />
                                {genForm.errors.division_ids && <p className="text-xs text-rose-600 mt-1">{genForm.errors.division_ids}</p>}
                            </div>

                            {/* Live Capacity Checker Banner */}
                            <div className={`p-3 rounded-md border flex items-center justify-between gap-3 text-xs ${
                                targetStudentsCount === 0
                                    ? 'bg-amber-50 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800/70 text-amber-800 dark:text-amber-200'
                                    : hasCapacityShortage
                                        ? 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200'
                                        : 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200'
                            }`}>
                                <div className="flex items-center gap-2 font-semibold">
                                    {targetStudentsCount === 0 || hasCapacityShortage ? <AlertCircle className="w-4 h-4 shrink-0" /> : <CheckCircle2 className="w-4 h-4 shrink-0" />}
                                    {targetStudentsCount === 0 ? (
                                        <span>
                                            لا يوجد طلاب مقيّدون بنشاط في هذه الشعب ضمن السنة الدراسية ({examSchedule.period?.semester?.academic_year?.name || 'الحالية'}). تأكد من ربط الجدول بفترة السنة الصحيحة أو ترفيع الطلاب.
                                        </span>
                                    ) : hasCapacityShortage ? (
                                        <span className="tabular-nums">
                                            عجز في السعة بمقدار {Math.abs(capacityDiff)} مقعد — يرجى إضافة قاعات أخرى أو تقليل الشعب.
                                        </span>
                                    ) : (
                                        <span className="tabular-nums">
                                            السعة كافية للتوزيع ({selectedCap} مقعد مقابل {targetStudentsCount} طالب — فائض {Math.max(0, capacityDiff)} مقعد).
                                        </span>
                                    )}
                                </div>
                            </div>

                            {/* Numbering & Strategy */}
                            <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div className="col-span-2 sm:col-span-4">
                                    <label className="block text-xs font-semibold mb-1">آلية التوزيع</label>
                                    <SelectInput
                                        value={genForm.data.strategy}
                                        onChange={(val) => genForm.setData('strategy', val || 'interleaved_grades')}
                                        options={[
                                            { value: 'interleaved_grades', label: 'متداخل بين الصفوف بالتناوب (قاعة مشتركة ضد الغش)' },
                                            { value: 'alphabetical', label: 'أبجدي حسب اسم الطالب' },
                                            { value: 'by_division', label: 'مجمّع حسب الصف والشعبة' },
                                            { value: 'random', label: 'عشوائي بالكامل' },
                                        ]}
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">يبدأ من رقم</label>
                                    <input
                                        type="number"
                                        min="1"
                                        className="erp-input w-full tabular-nums"
                                        value={genForm.data.start_number}
                                        onChange={(e) => genForm.setData('start_number', e.target.value)}
                                    />
                                    <span className="text-[10px] text-slate-400 tabular-nums">المتاح المقترح: {suggestedStartNumber}</span>
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">بادئة (اختياري)</label>
                                    <input
                                        type="text"
                                        className="erp-input w-full"
                                        placeholder="مثال: A-"
                                        value={genForm.data.prefix}
                                        onChange={(e) => genForm.setData('prefix', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">الأصفار البادئة (0–6)</label>
                                    <input
                                        type="number"
                                        min="0"
                                        max="6"
                                        className="erp-input w-full tabular-nums"
                                        value={genForm.data.padding}
                                        onChange={(e) => genForm.setData('padding', e.target.value)}
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">معاينة الترقيم</label>
                                    <div className="erp-input w-full bg-slate-50 dark:bg-slate-800/60 text-emerald-700 dark:text-emerald-400 font-bold text-xs flex items-center gap-1.5 tabular-nums" dir="ltr">
                                        {previewSeatNumbers.join(' , ')}
                                    </div>
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-slate-200 dark:border-slate-700">
                                <label className="flex items-center gap-2 text-xs font-semibold cursor-pointer text-slate-700 dark:text-slate-200">
                                    <input
                                        type="checkbox"
                                        checked={genForm.data.save_as_semester_default}
                                        onChange={(e) => genForm.setData('save_as_semester_default', e.target.checked)}
                                        className="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"
                                    />
                                    اعتماد هذه الأرقام كـ «أرقام جلوس أساسية للفصل»
                                </label>
                                <button
                                    type="submit"
                                    disabled={genForm.processing || targetStudentsCount === 0 || hasCapacityShortage || genForm.data.hall_ids.length === 0}
                                    className="erp-btn bg-emerald-700 hover:bg-emerald-800 disabled:opacity-50 text-white px-5 py-2 text-xs font-bold"
                                >
                                    {genForm.processing ? 'جاري التوزيع...' : 'تنفيذ التوزيع وتوليد الأرقام'}
                                </button>
                            </div>
                        </form>

                        {/* Copy from Semester Card */}
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                copyForm.post(route('academic.exam-schedules.seating.copy-semester', examSchedule.id), {
                                    onSuccess: () => setActiveTab('overview'),
                                });
                            }}
                            className="erp-card p-5 space-y-3 h-fit"
                        >
                            <div className="border-b border-slate-200 dark:border-slate-700 pb-3">
                                <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                    <Copy className="w-4 h-4 text-slate-500" />
                                    نسخ أرقام الفصل الدراسي
                                </h2>
                                <p className="text-[11px] text-slate-500 mt-0.5 leading-relaxed">
                                    إذا سبق اعتماد أرقام جلوس أساسية للطلاب في نفس الفصل (أو فصل آخر بالعام)، يمكنك نسخها فوراً لهذا الاختبار دون إعادة توليد.
                                </p>
                            </div>
                            <div>
                                <label className="block text-xs font-semibold mb-1.5">الفصل الدراسي المصدر</label>
                                <SelectInput
                                    value={copyForm.data.source_semester_id}
                                    onChange={(val) => copyForm.setData('source_semester_id', val ?? '')}
                                    options={yearSemesters.map((s) => ({ value: s.id, label: s.name }))}
                                    placeholder="اختر الفصل الدراسي..."
                                />
                            </div>
                            {copyForm.errors.semester && <p className="text-xs text-rose-600">{copyForm.errors.semester}</p>}
                            {copyForm.errors.schedule && <p className="text-xs text-rose-600">{copyForm.errors.schedule}</p>}
                            <button
                                type="submit"
                                disabled={copyForm.processing || !copyForm.data.source_semester_id}
                                className="erp-btn w-full border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 disabled:opacity-50 py-2 text-xs font-bold"
                            >
                                {copyForm.processing ? 'جاري النسخ...' : 'نسخ الأرقام الأساسية إلى هذا الاختبار'}
                            </button>
                        </form>
                    </div>
                )}

                {/* ════════════════════════════════════════════════════════════════
                    TAB 3: CARD THEME SETTINGS + LIVE PREVIEW
                ════════════════════════════════════════════════════════════════ */}
                {activeTab === 'theme' && (
                    <div className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                themeForm.post(route('academic.exam-schedules.seating.card-theme', examSchedule.id), {
                                    preserveScroll: true,
                                });
                            }}
                            className="erp-card p-5 space-y-4 lg:col-span-7"
                        >
                            <div className="border-b border-slate-200 dark:border-slate-700 pb-3">
                                <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                    <Palette className="w-4 h-4 text-emerald-700" />
                                    إعدادات تصميم البطاقات والملصقات
                                </h2>
                                <p className="text-[11px] text-slate-500 mt-0.5">
                                    تنعكس هذه الإعدادات مباشرةً على بطاقات الجلوس، وملصقات الطاولات، وملصقات الأبواب (عند تلوين القاعات).
                                </p>
                            </div>

                            <div>
                                <label className="block text-xs font-semibold mb-2">اللون الأساسي</label>
                                <div className="flex flex-wrap items-center gap-2">
                                    {PRESET_COLORS.map((c) => (
                                        <button
                                            key={c}
                                            type="button"
                                            onClick={() => themeForm.setData('primary_color', c)}
                                            className={`w-7 h-7 rounded border-2 transition-colors ${
                                                themeForm.data.primary_color === c
                                                    ? 'border-slate-900 dark:border-white'
                                                    : 'border-transparent hover:border-slate-300'
                                            }`}
                                            style={{ backgroundColor: c }}
                                            title={c}
                                        />
                                    ))}
                                    <input
                                        type="color"
                                        value={themeForm.data.primary_color}
                                        onChange={(e) => themeForm.setData('primary_color', e.target.value)}
                                        className="w-9 h-7 p-0.5 border border-slate-200 dark:border-slate-700 rounded cursor-pointer bg-white"
                                        title="لون مخصص"
                                    />
                                    <span className="text-[11px] text-slate-500 font-mono" dir="ltr">{themeForm.data.primary_color}</span>
                                </div>
                            </div>

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label className="block text-xs font-semibold mb-1">نمط التلوين</label>
                                    <SelectInput
                                        value={themeForm.data.color_by}
                                        onChange={(val) => themeForm.setData('color_by', val || 'fixed')}
                                        options={[
                                            { value: 'fixed', label: 'لون موحد لجميع البطاقات' },
                                            { value: 'grade', label: 'لون مميز لكل صف دراسي' },
                                            { value: 'hall', label: 'لون مميز لكل قاعة (يطابق ملصق الباب)' },
                                        ]}
                                    />
                                </div>
                                <div>
                                    <label className="block text-xs font-semibold mb-1">عدد البطاقات في ورقة A4</label>
                                    <SelectInput
                                        value={themeForm.data.cards_per_page}
                                        onChange={(val) => themeForm.setData('cards_per_page', Number(val || 6))}
                                        options={[
                                            { value: 4, label: '4 بطاقات / صفحة (مقاس كبير)' },
                                            { value: 6, label: '6 بطاقات / صفحة (قياسي متوازن)' },
                                            { value: 8, label: '8 بطاقات / صفحة (موفر للورق)' },
                                        ]}
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap gap-5 pt-1 text-xs">
                                <label className="flex items-center gap-2 cursor-pointer font-semibold text-slate-700 dark:text-slate-200">
                                    <input
                                        type="checkbox"
                                        checked={themeForm.data.show_timetable}
                                        onChange={(e) => themeForm.setData('show_timetable', e.target.checked)}
                                        className="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"
                                    />
                                    إظهار جدول الاختبارات المصغّر داخل البطاقة
                                </label>
                                <label className="flex items-center gap-2 cursor-pointer font-semibold text-slate-700 dark:text-slate-200">
                                    <input
                                        type="checkbox"
                                        checked={themeForm.data.show_photo}
                                        onChange={(e) => themeForm.setData('show_photo', e.target.checked)}
                                        className="rounded border-slate-300 text-emerald-700 focus:ring-emerald-600"
                                    />
                                    إظهار صورة الطالب (أو حرف بديل)
                                </label>
                            </div>

                            <div>
                                <div className="flex items-center justify-between mb-1">
                                    <label className="block text-xs font-semibold">نص تعليمات الاختبار (أسفل البطاقة وملصق الباب)</label>
                                    <span className="text-[10px] text-slate-400 tabular-nums">{String(themeForm.data.instructions || '').length}/500</span>
                                </div>
                                <textarea
                                    rows={3}
                                    maxLength={500}
                                    value={themeForm.data.instructions}
                                    onChange={(e) => themeForm.setData('instructions', e.target.value)}
                                    className="erp-input w-full text-xs leading-relaxed"
                                    placeholder="مثال: يرجى إحضار بطاقة الجلوس والحضور قبل بدء الاختبار بـ 15 دقيقة."
                                />
                                {themeForm.errors.instructions && <p className="text-xs text-rose-600 mt-1">{themeForm.errors.instructions}</p>}
                            </div>

                            <div className="pt-3 border-t border-slate-200 dark:border-slate-700 flex justify-end">
                                <button
                                    type="submit"
                                    disabled={themeForm.processing}
                                    className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-5 py-2 text-xs font-bold"
                                >
                                    {themeForm.processing ? 'جاري الحفظ...' : 'حفظ تصميم البطاقة'}
                                </button>
                            </div>
                        </form>

                        {/* Live Seat Card Preview */}
                        <div className="erp-card p-4 lg:col-span-5 space-y-3 lg:sticky lg:top-4">
                            <div className="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-2.5">
                                <h3 className="text-xs font-bold text-slate-900 dark:text-white">معاينة حية لبطاقة الجلوس</h3>
                                <span className="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 tabular-nums">
                                    {themeForm.data.cards_per_page} بطاقات / A4
                                </span>
                            </div>

                            <div className="border border-dashed border-slate-300 dark:border-slate-600 rounded-md p-2 bg-slate-50/60 dark:bg-slate-950/40">
                                <div className="bg-white text-slate-900 rounded border-2 overflow-hidden" style={{ borderColor: previewColor }}>
                                    {/* Header */}
                                    <div className="px-3 py-2 flex items-center justify-between gap-2 text-white" style={{ backgroundColor: previewColor }}>
                                        <div className="min-w-0">
                                            <div className="text-[9px] text-slate-100 truncate">
                                                {schoolMeta.school_name || 'مدارس القيم الأهلية'}
                                                {schoolMeta.branch_name ? ` — ${schoolMeta.branch_name}` : ''}
                                            </div>
                                            <div className="text-xs font-bold truncate">{examSchedule.title}</div>
                                            <div className="text-[9px] text-slate-200 truncate">
                                                {[examSchedule.period?.semester?.academic_year?.name, examSchedule.period?.semester?.name].filter(Boolean).join(' • ')}
                                            </div>
                                        </div>
                                        <div className="bg-white rounded px-2 py-1 text-center shrink-0 min-w-[66px]">
                                            <div className="text-[8px] font-bold text-slate-500 leading-none">رقم الجلوس</div>
                                            <div className="text-sm font-bold leading-tight mt-0.5 tabular-nums" dir="ltr" style={{ color: previewColor }}>
                                                {sampleAssignment?.seat_number || previewSeatNumbers[0]}
                                            </div>
                                            <div className="text-[7px] font-bold text-slate-400 border-t border-slate-200 mt-0.5 pt-0.5 tabular-nums">
                                                مقعد #{sampleAssignment?.seat_index || 1}
                                            </div>
                                        </div>
                                    </div>

                                    {/* Body */}
                                    <div className="p-2.5 space-y-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="space-y-1 flex-1 text-[10px]">
                                                <div className="flex border-b border-slate-100 pb-1">
                                                    <span className="w-20 text-slate-500 font-bold shrink-0">اسم الطالب:</span>
                                                    <span className="font-bold text-slate-900 truncate">
                                                        {sampleAssignment?.enrollment?.student?.user?.name || 'أحمد محمد عبد الله'}
                                                    </span>
                                                </div>
                                                <div className="flex border-b border-slate-100 pb-1">
                                                    <span className="w-20 text-slate-500 font-bold shrink-0">الصف والشعبة:</span>
                                                    <span className="font-bold text-slate-800 truncate">
                                                        {sampleAssignment
                                                            ? `${sampleAssignment.enrollment?.division?.grade?.name || ''} — ${sampleAssignment.enrollment?.division?.name || ''}`
                                                            : 'الصف السادس — أ'}
                                                    </span>
                                                </div>
                                                <div className="flex">
                                                    <span className="w-20 text-slate-500 font-bold shrink-0">قاعة الاختبار:</span>
                                                    <span className="font-bold truncate" style={{ color: previewColor }}>
                                                        {sampleAssignment?.hall?.name || 'قاعة 1'}
                                                    </span>
                                                </div>
                                            </div>

                                            {themeForm.data.show_photo && (
                                                <div className="w-11 h-14 border border-dashed border-slate-300 rounded bg-slate-50 flex items-center justify-center text-sm font-bold text-slate-400 shrink-0">
                                                    {(sampleAssignment?.enrollment?.student?.user?.name || 'أ').slice(0, 1)}
                                                </div>
                                            )}
                                        </div>

                                        {themeForm.data.show_timetable && (
                                            <div className="pt-1.5 border-t border-dashed border-slate-300">
                                                <div className="text-[8px] font-bold text-slate-500 mb-1">جدول الاختبارات:</div>
                                                <div className="grid grid-cols-2 gap-1">
                                                    {sampleItems.map((it, idx) => (
                                                        <div key={idx} className="bg-slate-50 border border-slate-200 rounded-[2px] px-1.5 py-0.5 text-[8.5px] truncate">
                                                            <strong className="text-slate-900">{it.subject}</strong>
                                                            {it.date && <span className="text-slate-500 mr-1 tabular-nums">{it.date}</span>}
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                    </div>

                                    {/* Footer */}
                                    <div className="bg-slate-50 border-t border-slate-200 px-2.5 py-1.5 flex items-center justify-between gap-2 text-[8px] text-slate-600">
                                        <span className="truncate">{themeForm.data.instructions || 'يرجى إحضار هذه البطاقة في جميع أيام الاختبارات.'}</span>
                                        <span className="shrink-0 font-bold text-slate-700 border-r border-slate-200 pr-2">ختم لجنة الاختبارات</span>
                                    </div>
                                </div>
                            </div>

                            <p className="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                                • تمثّل الخطوط المتقطعة حدود القص الفعلية في ملف الـ PDF.
                                <br />• اضغط «حفظ تصميم البطاقة» قبل طباعة الملفات ليُطبَّق التغيير.
                            </p>
                        </div>
                    </div>
                )}
            </div>

            {/* ── Edit Seat Modal ── */}
            {editingSeat && (
                <div className="fixed inset-0 z-50 bg-black/40 flex items-center justify-center p-4">
                    <div className="erp-modal w-full max-w-md bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-[10px]">
                        <div className="flex items-center justify-between px-5 py-3.5 border-b border-slate-200 dark:border-slate-700">
                            <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                تعديل مقعد: {editingSeat.enrollment?.student?.user?.name}
                            </h3>
                            <button type="button" onClick={() => setEditingSeat(null)} className="text-slate-400 hover:text-slate-600">
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <form onSubmit={submitEditSeat} className="p-5 space-y-3">
                            <div>
                                <label className="block text-xs font-semibold mb-1">القاعة</label>
                                <SelectInput
                                    value={editSeatForm.data.hall_id}
                                    onChange={(val) => editSeatForm.setData('hall_id', val)}
                                    options={halls.map((h) => {
                                        const cap = h.effective_capacity || h.capacity;
                                        const used = hallAssignedMap[h.id] || 0;
                                        return { value: h.id, label: `${h.name} (${used}/${cap})` };
                                    })}
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold mb-1">رقم الجلوس</label>
                                <input
                                    type="text"
                                    className="erp-input w-full tabular-nums"
                                    value={editSeatForm.data.seat_number}
                                    onChange={(e) => editSeatForm.setData('seat_number', e.target.value)}
                                    required
                                />
                                {editSeatForm.errors.seat_number && <p className="text-xs text-rose-600 mt-1">{editSeatForm.errors.seat_number}</p>}
                            </div>
                            <div className="flex justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setEditingSeat(null)} className="erp-btn border border-slate-200 dark:border-slate-700 px-4 py-2 text-xs">
                                    إلغاء
                                </button>
                                <button type="submit" disabled={editSeatForm.processing} className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-5 py-2 text-xs font-bold">
                                    {editSeatForm.processing ? 'جاري الحفظ...' : 'حفظ التعديل'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}
