import React from 'react';
import { Head } from '@inertiajs/react';
import { Printer } from 'lucide-react';

export default function PrintHallRoster({
    examSchedule,
    hallSummary = [],
    assignmentsByHall = {},
    subjectsByDivision = {},
    mode = 'roster',
    schoolName = 'مدارس القيم',
}) {
    return (
        <div dir="rtl" className="min-h-screen bg-slate-100 p-4 print:bg-white print:p-0">
            <Head title={`${mode === 'door' ? 'ملصقات أبواب القاعات' : 'كشف مناداة القاعات'} - ${examSchedule.title}`} />

            <div className="max-w-5xl mx-auto mb-4 flex items-center justify-between bg-white border border-slate-200 rounded-lg p-3 print:hidden">
                <h1 className="text-sm font-bold text-slate-900">
                    {mode === 'door' ? 'ملصقات أبواب القاعات' : 'كشوف مناداة وحضور القاعات'} — {examSchedule.title}
                </h1>
                <button
                    onClick={() => window.print()}
                    className="bg-emerald-700 hover:bg-emerald-800 text-white px-4 py-2 rounded text-xs font-bold flex items-center gap-1.5"
                >
                    <Printer className="w-4 h-4" />
                    طباعة
                </button>
            </div>

            <div className="max-w-5xl mx-auto space-y-6">
                {hallSummary.map((hs) => {
                    const seats = assignmentsByHall[hs.hall_id] || [];
                    if (mode === 'door') {
                        return (
                            <div key={hs.hall_id} className="bg-white border-2 border-slate-900 rounded-lg p-8 text-center break-after-page space-y-6">
                                <div className="text-sm font-semibold text-slate-600">{schoolName}</div>
                                <div className="text-lg font-bold text-slate-800">{examSchedule.title}</div>
                                <div className="text-5xl font-black text-emerald-800 py-4 border-y-2 border-slate-200">
                                    {hs.hall_name}
                                </div>
                                {(hs.building || hs.floor) && (
                                    <div className="text-base text-slate-600">{[hs.building, hs.floor].filter(Boolean).join(' — ')}</div>
                                )}
                                <div className="grid grid-cols-2 gap-4 text-sm max-w-md mx-auto">
                                    <div className="border border-slate-300 rounded p-3">
                                        <div className="text-xs text-slate-500">إجمالي الطلاب</div>
                                        <div className="text-2xl font-bold tabular-nums">{hs.assigned_count}</div>
                                    </div>
                                    <div className="border border-slate-300 rounded p-3">
                                        <div className="text-xs text-slate-500">أرقام الجلوس</div>
                                        <div className="text-lg font-bold tabular-nums">{hs.first_seat} — {hs.last_seat}</div>
                                    </div>
                                </div>
                                <div className="max-w-lg mx-auto">
                                    <h3 className="text-xs font-bold text-slate-500 mb-2">تفصيل الصفوف المتواجدة داخل القاعة</h3>
                                    <table className="w-full text-sm border border-slate-300">
                                        <thead className="bg-slate-100">
                                            <tr>
                                                <th className="p-2 border border-slate-300">الصف</th>
                                                <th className="p-2 border border-slate-300">العدد</th>
                                                <th className="p-2 border border-slate-300">مدى أرقام الجلوس</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {hs.grades_breakdown.map((g, idx) => (
                                                <tr key={idx}>
                                                    <td className="p-2 border border-slate-300 font-bold">{g.grade_name}</td>
                                                    <td className="p-2 border border-slate-300 tabular-nums">{g.count}</td>
                                                    <td className="p-2 border border-slate-300 tabular-nums">{g.first_seat} — {g.last_seat}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        );
                    }

                    return (
                        <div key={hs.hall_id} className="bg-white border border-slate-300 rounded-lg p-5 break-after-page">
                            <div className="flex items-center justify-between border-b-2 border-slate-800 pb-3 mb-4">
                                <div>
                                    <div className="text-xs text-slate-500">{schoolName}</div>
                                    <h2 className="text-base font-bold text-slate-900">
                                        كشف مناداة وحضور — {hs.hall_name}
                                    </h2>
                                    <div className="text-xs text-slate-600">{examSchedule.title} • {examSchedule.period?.semester?.name}</div>
                                </div>
                                <div className="text-left text-xs space-y-0.5 tabular-nums">
                                    <div>العدد: <strong>{hs.assigned_count}</strong> / {hs.capacity}</div>
                                    <div>الأرقام: <strong>{hs.first_seat} — {hs.last_seat}</strong></div>
                                    {hs.is_mixed && <div className="text-amber-700 font-bold">قاعة مشتركة بين عدة صفوف</div>}
                                </div>
                            </div>

                            <table className="w-full text-right text-xs border border-slate-300">
                                <thead className="bg-slate-100">
                                    <tr>
                                        <th className="p-2 border border-slate-300 w-10 text-center">م</th>
                                        <th className="p-2 border border-slate-300 w-24 text-center">رقم الجلوس</th>
                                        <th className="p-2 border border-slate-300">اسم الطالب</th>
                                        <th className="p-2 border border-slate-300">الصف والشعبة</th>
                                        <th className="p-2 border border-slate-300">المواد</th>
                                        <th className="p-2 border border-slate-300 w-24 text-center">الحضور / التوقيع</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {seats.map((s, idx) => (
                                        <tr key={s.id}>
                                            <td className="p-2 border border-slate-300 text-center tabular-nums">{idx + 1}</td>
                                            <td className="p-2 border border-slate-300 text-center font-bold tabular-nums">{s.seat_number}</td>
                                            <td className="p-2 border border-slate-300 font-semibold">{s.enrollment?.student?.user?.name}</td>
                                            <td className="p-2 border border-slate-300">
                                                {s.enrollment?.division?.grade?.name} — {s.enrollment?.division?.name}
                                            </td>
                                            <td className="p-2 border border-slate-300 text-[10px]">
                                                {subjectsByDivision[s.enrollment?.division_id] || '-'}
                                            </td>
                                            <td className="p-2 border border-slate-300"></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
