import React from 'react';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';

const AUTO_PALETTE = ['#1e5e3a', '#1d4ed8', '#7c2d12', '#6d28d9', '#0f766e', '#b45309', '#be123c', '#334155'];

export default function PrintSeatCards({
    examSchedule,
    assignments = [],
    timetableByDivision = {},
    schoolName = 'مدارس القيم',
    cardTheme = {},
}) {
    const colorBy = cardTheme.color_by || 'fixed';
    const fixedColor = cardTheme.primary_color || '#1e5e3a';
    const cardsPerPage = Number(cardTheme.cards_per_page || 6);
    const showTimetable = cardTheme.show_timetable ?? true;
    const showPhoto = cardTheme.show_photo ?? false;

    const getColorForCard = (assignment) => {
        if (colorBy === 'grade') {
            const gid = Number(assignment.enrollment?.division?.grade_id || 0);
            return AUTO_PALETTE[gid % AUTO_PALETTE.length];
        }
        if (colorBy === 'hall') {
            const hid = Number(assignment.hall_id || 0);
            return AUTO_PALETTE[hid % AUTO_PALETTE.length];
        }
        return fixedColor;
    };

    const gridCols = cardsPerPage === 4 ? 'grid-cols-2' : cardsPerPage === 8 ? 'grid-cols-2' : 'grid-cols-2';

    return (
        <div dir="rtl" className="min-h-screen bg-slate-100 p-4 print:bg-white print:p-0">
            <Head title={`بطاقات أرقام الجلوس - ${examSchedule.title}`} />

            <div className="max-w-5xl mx-auto mb-4 flex items-center justify-between bg-white border border-slate-200 rounded-lg p-3 print:hidden">
                <div>
                    <h1 className="text-sm font-bold text-slate-900">معاينة بطاقات أرقام الجلوس ({assignments.length} بطاقة)</h1>
                    <p className="text-xs text-slate-500">{examSchedule.title} — {examSchedule.period?.semester?.name}</p>
                </div>
                <button
                    onClick={() => window.print()}
                    className="bg-emerald-700 hover:bg-emerald-800 text-white px-4 py-2 rounded text-xs font-bold flex items-center gap-1.5"
                >
                    <Printer className="w-4 h-4" />
                    طباعة البطاقات (A4)
                </button>
            </div>

            <div className={`max-w-5xl mx-auto grid ${gridCols} gap-3 print:gap-2`}>
                {assignments.map((a) => {
                    const color = getColorForCard(a);
                    const studentName = a.enrollment?.student?.user?.name || '-';
                    const gradeName = a.enrollment?.division?.grade?.name || '';
                    const divisionName = a.enrollment?.division?.name || '';
                    const hallName = a.hall?.name || '-';
                    const location = [a.hall?.building, a.hall?.floor].filter(Boolean).join(' - ');
                    const scheduleItems = timetableByDivision[a.enrollment?.division_id] || [];

                    return (
                        <div
                            key={a.id}
                            className="bg-white border-2 rounded-lg overflow-hidden break-inside-avoid flex flex-col"
                            style={{ borderColor: color }}
                        >
                            {/* Card Header */}
                            <div className="px-3 py-2 text-white flex items-center justify-between" style={{ backgroundColor: color }}>
                                <div>
                                    <div className="text-[11px] opacity-90">{schoolName}</div>
                                    <div className="text-xs font-bold">{examSchedule.title}</div>
                                </div>
                                <div className="bg-white text-slate-900 rounded px-2.5 py-1 text-center leading-tight">
                                    <div className="text-[9px] text-slate-500 font-semibold">رقم الجلوس</div>
                                    <div className="text-base font-black tabular-nums" style={{ color }}>{a.seat_number}</div>
                                </div>
                            </div>

                            {/* Body */}
                            <div className="p-3 flex-1 space-y-2 text-xs">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="space-y-1 flex-1">
                                        <div>
                                            <span className="text-slate-500">الطالب: </span>
                                            <strong className="text-slate-900">{studentName}</strong>
                                        </div>
                                        <div>
                                            <span className="text-slate-500">الصف والشعبة: </span>
                                            <strong className="text-slate-800">{gradeName} — {divisionName}</strong>
                                        </div>
                                        <div>
                                            <span className="text-slate-500">القاعة: </span>
                                            <strong style={{ color }}>{hallName}</strong>
                                            {location && <span className="text-slate-500"> ({location})</span>}
                                        </div>
                                    </div>
                                    {showPhoto && a.enrollment?.student?.user?.avatar && (
                                        <img
                                            src={`/storage/${a.enrollment.student.user.avatar}`}
                                            alt=""
                                            className="w-12 h-14 object-cover rounded border border-slate-200"
                                        />
                                    )}
                                </div>

                                {showTimetable && scheduleItems.length > 0 && (
                                    <div className="border-t border-slate-200 pt-1.5">
                                        <div className="grid grid-cols-2 gap-x-2 gap-y-0.5 text-[10px]">
                                            {scheduleItems.slice(0, 6).map((item, idx) => (
                                                <div key={idx} className="flex justify-between gap-1 text-slate-700">
                                                    <span className="truncate font-semibold">{item.subject}</span>
                                                    <span className="tabular-nums text-slate-500 shrink-0">{item.exam_date}</span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </div>

                            {/* Footer */}
                            {cardTheme.instructions && (
                                <div className="px-3 py-1.5 bg-slate-50 border-t border-slate-200 text-[9.5px] text-slate-600 text-center">
                                    {cardTheme.instructions}
                                </div>
                            )}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
