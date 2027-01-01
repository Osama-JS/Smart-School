import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import SelectInput from '@/Components/SelectInput';
import { Users, Shuffle, Copy, Printer, FileText, DoorOpen, Palette, ArrowRight, Check, Edit3, X } from 'lucide-react';

const PRESET_COLORS = ['#1e5e3a', '#1d4ed8', '#7c2d12', '#6d28d9', '#0f766e', '#334155'];

export default function ExamSeating({
    examSchedule,
    halls = [],
    assignments = [],
    hallSummary = [],
    yearSemesters = [],
    divisions = [],
    scheduleDivIds = [],
    suggestedStartNumber = 101,
}) {
    const [selectedHallFilter, setSelectedHallFilter] = useState('all');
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

    const openEditSeat = (a) => {
        setEditingSeat(a);
        editSeatForm.setData({
            hall_id: a.hall_id,
            seat_number: a.seat_number,
        });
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

    const copyForm = useForm({
        source_semester_id: examSchedule.period?.semester_id || '',
    });

    const theme = examSchedule.card_theme || {};
    const themeForm = useForm({
        primary_color: theme.primary_color || '#1e5e3a',
        accent_color: theme.accent_color || '#0f766e',
        color_by: theme.color_by || 'fixed',
        cards_per_page: theme.cards_per_page || 6,
        show_timetable: theme.show_timetable ?? true,
        show_photo: theme.show_photo ?? false,
        instructions: theme.instructions || 'يرجى إحضار بطاقة الجلوس والحضور قبل بدء الاختبار بـ 15 دقيقة.',
    });

    const toggleHall = (id) => {
        const next = genForm.data.hall_ids.includes(id)
            ? genForm.data.hall_ids.filter((x) => x !== id)
            : [...genForm.data.hall_ids, id];
        genForm.setData('hall_ids', next);
    };

    const selectedCap = halls
        .filter((h) => genForm.data.hall_ids.includes(h.id))
        .reduce((sum, h) => sum + Number(h.effective_capacity || h.capacity || 0), 0);

    const visibleAssignments = selectedHallFilter === 'all'
        ? assignments
        : assignments.filter((a) => String(a.hall_id) === String(selectedHallFilter));

    return (
        <AdminLayout>
            <Head title={`توزيع الطلاب وأرقام الجلوس - ${examSchedule.title}`} />

            <div className="erp-page-header">
                <div className="flex items-center gap-3">
                    <div className="erp-page-header-icon">
                        <Users className="w-5 h-5" />
                    </div>
                    <div>
                        <h1 className="text-lg font-bold text-slate-900 dark:text-white">
                            توزيع الطلاب وأرقام الجلوس — {examSchedule.title}
                        </h1>
                        <p className="text-xs text-slate-500 dark:text-slate-400">
                            {examSchedule.period?.semester?.academic_year?.name} • {examSchedule.period?.semester?.name} • {examSchedule.period?.month_name}
                        </p>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Link href={route('academic.exam-schedules.show', examSchedule.id)} className="erp-btn border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs flex items-center gap-1.5">
                        <ArrowRight className="w-3.5 h-3.5" />
                        العودة للجدول
                    </Link>
                    <a
                        href={route('academic.exam-schedules.print-seat-cards', {
                            examSchedule: examSchedule.id,
                            ...(selectedHallFilter !== 'all' ? { hall_id: selectedHallFilter } : {}),
                        })}
                        target="_blank"
                        rel="noreferrer"
                        className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-3 py-1.5 text-xs font-bold flex items-center gap-1.5"
                    >
                        <Printer className="w-3.5 h-3.5" />
                        طباعة البطاقات (PDF)
                    </a>
                    <a
                        href={route('academic.exam-schedules.print-hall-roster', {
                            examSchedule: examSchedule.id,
                            mode: 'roster',
                            ...(selectedHallFilter !== 'all' ? { hall_id: selectedHallFilter } : {}),
                        })}
                        target="_blank"
                        rel="noreferrer"
                        className="erp-btn border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs flex items-center gap-1.5"
                    >
                        <FileText className="w-3.5 h-3.5" />
                        كشف المناداة (PDF)
                    </a>
                    <a
                        href={route('academic.exam-schedules.print-hall-roster', {
                            examSchedule: examSchedule.id,
                            mode: 'door',
                            ...(selectedHallFilter !== 'all' ? { hall_id: selectedHallFilter } : {}),
                        })}
                        target="_blank"
                        rel="noreferrer"
                        className="erp-btn border border-slate-200 dark:border-slate-700 px-3 py-1.5 text-xs flex items-center gap-1.5"
                    >
                        <DoorOpen className="w-3.5 h-3.5" />
                        ملصقات الأبواب (PDF)
                    </a>
                </div>
            </div>

            <div className="mt-4 grid grid-cols-1 lg:grid-cols-3 gap-4">
                {/* Generate new seats */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        genForm.post(route('academic.exam-schedules.seating.generate', examSchedule.id));
                    }}
                    className="erp-card p-4 space-y-3 lg:col-span-2"
                >
                    <div className="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-2.5">
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Shuffle className="w-4 h-4 text-emerald-700" />
                            توليد توزيع وأرقام جلوس جديدة
                        </h2>
                        <span className="erp-badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200 tabular-nums">
                            سعة القاعات المحددة: {selectedCap}
                        </span>
                    </div>

                    <div>
                        <label className="block text-xs font-semibold mb-1.5">اختر القاعات المتاحة (يمكن دمج عدة صفوف داخل القاعة):</label>
                        <div className="flex flex-wrap gap-2">
                            {halls.map((h) => {
                                const active = genForm.data.hall_ids.includes(h.id);
                                return (
                                    <button
                                        key={h.id}
                                        type="button"
                                        onClick={() => toggleHall(h.id)}
                                        className={`px-3 py-1.5 rounded border text-xs font-semibold flex items-center gap-1.5 transition-colors ${
                                            active
                                                ? 'bg-emerald-700 text-white border-emerald-700'
                                                : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                                        }`}
                                    >
                                        {active && <Check className="w-3.5 h-3.5" />}
                                        {h.name} ({h.effective_capacity || h.capacity})
                                    </button>
                                );
                            })}
                        </div>
                        {genForm.errors.hall_ids && <p className="text-xs text-red-600 mt-1">{genForm.errors.hall_ids}</p>}
                    </div>

                    <div>
                        <label className="block text-xs font-semibold mb-1">الشعب المستهدفة بالتوزيع (اختياري — افتراضياً شعب الجدول):</label>
                        <SelectInput
                            isMulti={true}
                            value={genForm.data.division_ids}
                            onChange={(vals) => genForm.setData('division_ids', Array.isArray(vals) ? vals : [])}
                            options={divisions.map((d) => ({
                                value: d.id,
                                label: `${d.grade?.name || ''} - ${d.name}`,
                            }))}
                            placeholder="اختر الشعب المستهدفة..."
                        />
                        {genForm.errors.division_ids && <p className="text-xs text-red-600 mt-1">{genForm.errors.division_ids}</p>}
                    </div>

                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div className="col-span-2">
                            <label className="block text-xs font-semibold mb-1">آلية التوزيع</label>
                            <SelectInput
                                value={genForm.data.strategy}
                                onChange={(val) => genForm.setData('strategy', val || 'interleaved_grades')}
                                options={[
                                    { value: 'interleaved_grades', label: 'متداخل بين الصفوف (قاعة مشتركة ضد الغش)' },
                                    { value: 'alphabetical', label: 'أبجدي حسب اسم الطالب' },
                                    { value: 'by_division', label: 'مجمّع حسب الصف والشعبة' },
                                    { value: 'random', label: 'عشوائي بالكامل' },
                                ]}
                            />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold mb-1">يبدأ من رقم (المتاح: {suggestedStartNumber})</label>
                            <input type="number" min="1" className="erp-input w-full tabular-nums" value={genForm.data.start_number} onChange={(e) => genForm.setData('start_number', e.target.value)} />
                        </div>
                        <div>
                            <label className="block text-xs font-semibold mb-1">بادئة (اختياري)</label>
                            <input type="text" className="erp-input w-full" placeholder="مثال: A-" value={genForm.data.prefix} onChange={(e) => genForm.setData('prefix', e.target.value)} />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200 dark:border-slate-700">
                        <label className="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                            <input
                                type="checkbox"
                                checked={genForm.data.save_as_semester_default}
                                onChange={(e) => genForm.setData('save_as_semester_default', e.target.checked)}
                                className="rounded"
                            />
                            اعتماد هذه الأرقام كـ «أرقام جلوس أساسية للفصل»
                        </label>
                        <button type="submit" disabled={genForm.processing} className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-5 py-2 text-xs font-bold">
                            {genForm.processing ? 'جاري التوزيع...' : 'تنفيذ التوزيع وتوليد الأرقام'}
                        </button>
                    </div>
                </form>

                {/* Copy from semester + Card theme */}
                <div className="space-y-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            copyForm.post(route('academic.exam-schedules.seating.copy-semester', examSchedule.id));
                        }}
                        className="erp-card p-4 space-y-3"
                    >
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Copy className="w-4 h-4 text-slate-500" />
                            اعتماد أرقام الفصل الدراسي
                        </h2>
                        <SelectInput
                            value={copyForm.data.source_semester_id}
                            onChange={(val) => copyForm.setData('source_semester_id', val ?? '')}
                            options={yearSemesters.map((s) => ({ value: s.id, label: s.name }))}
                            placeholder="اختر الفصل الدراسي..."
                        />
                        {copyForm.errors.semester && <p className="text-xs text-red-600">{copyForm.errors.semester}</p>}
                        {copyForm.errors.schedule && <p className="text-xs text-red-600">{copyForm.errors.schedule}</p>}
                        <button type="submit" disabled={copyForm.processing} className="erp-btn w-full border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 py-2 text-xs font-bold">
                            نسخ الأرقام الأساسية إلى هذا الاختبار
                        </button>
                    </form>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            themeForm.post(route('academic.exam-schedules.seating.card-theme', examSchedule.id));
                        }}
                        className="erp-card p-4 space-y-3"
                    >
                        <h2 className="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <Palette className="w-4 h-4 text-emerald-700" />
                            تخصيص لون بطاقات الجلوس
                        </h2>
                        <div className="flex items-center gap-2">
                            {PRESET_COLORS.map((c) => (
                                <button
                                    key={c}
                                    type="button"
                                    onClick={() => themeForm.setData('primary_color', c)}
                                    className={`w-6 h-6 rounded border-2 ${themeForm.data.primary_color === c ? 'border-slate-900 dark:border-white' : 'border-transparent'}`}
                                    style={{ backgroundColor: c }}
                                />
                            ))}
                            <input
                                type="color"
                                value={themeForm.data.primary_color}
                                onChange={(e) => themeForm.setData('primary_color', e.target.value)}
                                className="w-7 h-6 p-0 border border-slate-200 rounded cursor-pointer"
                            />
                        </div>
                        <div className="grid grid-cols-2 gap-2">
                            <SelectInput
                                value={themeForm.data.color_by}
                                onChange={(val) => themeForm.setData('color_by', val || 'fixed')}
                                options={[
                                    { value: 'fixed', label: 'لون موحد' },
                                    { value: 'grade', label: 'لون مختلف لكل صف' },
                                    { value: 'hall', label: 'لون مختلف لكل قاعة' },
                                ]}
                            />
                            <SelectInput
                                value={themeForm.data.cards_per_page}
                                onChange={(val) => themeForm.setData('cards_per_page', Number(val || 6))}
                                options={[
                                    { value: 4, label: '4 بطاقات / A4' },
                                    { value: 6, label: '6 بطاقات / A4' },
                                    { value: 8, label: '8 بطاقات / A4' },
                                ]}
                            />
                        </div>
                        <div className="flex gap-4 text-xs">
                            <label className="flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" checked={themeForm.data.show_timetable} onChange={(e) => themeForm.setData('show_timetable', e.target.checked)} />
                                جدول الاختبار
                            </label>
                            <label className="flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" checked={themeForm.data.show_photo} onChange={(e) => themeForm.setData('show_photo', e.target.checked)} />
                                صورة الطالب
                            </label>
                        </div>
                        <button type="submit" disabled={themeForm.processing} className="erp-btn w-full bg-slate-900 dark:bg-slate-700 text-white py-2 text-xs font-bold">
                            حفظ تصميم البطاقة
                        </button>
                    </form>
                </div>
            </div>

            {/* Hall utilization summary (highlights mixed-grade halls) */}
            {hallSummary.length > 0 && (
                <div className="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                    {hallSummary.map((hs) => (
                        <div key={hs.hall_id} className="stat-card p-4 space-y-2">
                            <div className="flex items-center justify-between">
                                <div>
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">{hs.hall_name}</h3>
                                    <p className="text-[11px] text-slate-500">
                                        من {hs.first_seat} إلى {hs.last_seat}
                                    </p>
                                </div>
                                <span className="erp-badge bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 tabular-nums">
                                    {hs.assigned_count} / {hs.capacity}
                                </span>
                            </div>
                            <div className="flex flex-wrap gap-1.5 pt-1">
                                {hs.grades_breakdown.map((g, i) => (
                                    <span key={i} className="erp-badge bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 text-[11px]">
                                        {g.grade_name}: {g.count}
                                    </span>
                                ))}
                                {hs.is_mixed && (
                                    <span className="erp-badge bg-amber-50 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300 text-[11px]">
                                        قاعة مشتركة
                                    </span>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            )}

            {/* Assigned students table */}
            <div className="mt-4 erp-card overflow-hidden">
                <div className="px-4 py-3 border-b border-slate-200 dark:border-slate-700 flex flex-wrap items-center justify-between gap-2">
                    <h3 className="text-sm font-bold text-slate-900 dark:text-white tabular-nums">
                        الطلاب الموزَّعون ({visibleAssignments.length})
                    </h3>
                    <div className="w-56">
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
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-right text-sm">
                        <thead className="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                            <tr>
                                <th className="px-4 py-2.5 font-semibold">رقم الجلوس</th>
                                <th className="px-4 py-2.5 font-semibold">اسم الطالب</th>
                                <th className="px-4 py-2.5 font-semibold">الصف والشعبة</th>
                                <th className="px-4 py-2.5 font-semibold">القاعة</th>
                                <th className="px-4 py-2.5 font-semibold text-center">المقعد</th>
                                <th className="px-4 py-2.5 font-semibold text-center">تعديل</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200 dark:divide-slate-700/60 bg-white dark:bg-slate-900">
                            {visibleAssignments.map((a) => (
                                <tr key={a.id}>
                                    <td className="px-4 py-2.5 font-bold text-emerald-700 dark:text-emerald-400 tabular-nums">{a.seat_number}</td>
                                    <td className="px-4 py-2.5 font-medium text-slate-900 dark:text-white">{a.enrollment?.student?.user?.name}</td>
                                    <td className="px-4 py-2.5 text-xs text-slate-600 dark:text-slate-300">
                                        {a.enrollment?.division?.grade?.name} - {a.enrollment?.division?.name}
                                    </td>
                                    <td className="px-4 py-2.5 text-xs text-slate-700 dark:text-slate-200">{a.hall?.name}</td>
                                    <td className="px-4 py-2.5 text-center text-xs tabular-nums text-slate-500">#{a.seat_index}</td>
                                    <td className="px-4 py-2.5 text-center">
                                        <button
                                            type="button"
                                            onClick={() => openEditSeat(a)}
                                            className="p-1.5 rounded border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300"
                                            title="نقل قاعة أو تعديل رقم الجلوس"
                                        >
                                            <Edit3 className="w-3.5 h-3.5" />
                                        </button>
                                    </td>
                                </tr>
                            ))}
                            {visibleAssignments.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-4 py-8 text-center text-xs text-slate-500">
                                        لم يتم توزيع الطلاب بعد. اختر القاعات واضغط «تنفيذ التوزيع وتوليد الأرقام».
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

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
                                    options={halls.map((h) => ({ value: h.id, label: h.name }))}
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
                                {editSeatForm.errors.seat_number && <p className="text-xs text-red-600 mt-1">{editSeatForm.errors.seat_number}</p>}
                            </div>
                            <div className="flex justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-700">
                                <button type="button" onClick={() => setEditingSeat(null)} className="erp-btn border border-slate-200 dark:border-slate-700 px-4 py-2 text-xs">إلغاء</button>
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
