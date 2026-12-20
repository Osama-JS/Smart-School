import React, { useState } from 'react';
import { Head, useForm, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { CheckCircle, CornerUpLeft, ArrowRight, User, Calendar, Briefcase, FileText, Download, Image as ImageIcon, Eye, File, Clock, AlertCircle, Database, FileSpreadsheet, Loader2 } from 'lucide-react';
import { exportReportToPDF, exportReportToExcel } from '@/Utils/ExportReport';
import { ClassroomVisitFormPrintView } from '@/Components/Reports/ClassroomVisitFormMatrix';
import DisciplinaryCouncilReportSheet, { isDisciplinaryCouncilTemplate } from '@/Components/Reports/DisciplinaryCouncilReportView';

export default function ReviewReport({ auth, report }) {
    const { data, setData, post, processing, errors } = useForm({
        status: report.status === 'pending' ? 'reviewed' : report.status,
        manager_notes: report.manager_notes || ''
    });

    const [isExportingPDF, setIsExportingPDF] = useState(false);
    const [isExportingExcel, setIsExportingExcel] = useState(false);

    const handleExportPDF = async () => {
        setIsExportingPDF(true);
        try {
            await exportReportToPDF('printable-report', `تقرير_${report.submitter?.name || 'موظف'}`);
        } finally {
            setIsExportingPDF(false);
        }
    };

    const { logo_url } = usePage().props;
    const isDisciplinaryCouncil = isDisciplinaryCouncilTemplate(report.template);

    const handleExportExcel = async () => {
        setIsExportingExcel(true);
        try {
            await exportReportToExcel(report, logo_url);
        } finally {
            setIsExportingExcel(false);
        }
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route('reports.review', report.id));
    };

    const renderFieldValue = (field, value) => {
        // data_source fields always render their own UI (even when empty array)
        if (field.type !== 'data_source') {
            if (value === null || value === undefined || value === '') {
                return <span className="text-slate-400 italic">لم يتم إدخال قيمة</span>;
            }
        }

        switch (field.type) {
            case 'checkbox':
                return value ? (
                    <span className="bg-emerald-50 text-emerald-600 px-2 py-1 rounded text-xs font-bold inline-flex items-center gap-1">
                        <CheckCircle size={12} /> نعم
                    </span>
                ) : (
                    <span className="bg-slate-100 text-slate-500 px-2 py-1 rounded text-xs font-bold">لا</span>
                );
            case 'image':
                return (
                    <div className="mt-2">
                        <a href={`/storage/${value}`} target="_blank" rel="noreferrer" className="group relative block w-40 h-40 sm:w-48 sm:h-48 rounded-2xl overflow-hidden border-2 border-slate-200 dark:border-slate-700 hover:border-primary-500 transition-all shadow-sm hover:shadow-lg">
                            <img src={`/storage/${value}`} alt="مرفق" className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500" />
                            <div className="absolute inset-0 bg-slate-900/50 opacity-0 group-hover:opacity-100 transition-opacity flex flex-col items-center justify-center text-white backdrop-blur-sm">
                                <Eye size={24} className="mb-2" />
                                <span className="font-bold text-sm">عرض الصورة</span>
                            </div>
                        </a>
                    </div>
                );
            case 'file':
                return (
                    <a href={`/storage/${value}`} target="_blank" rel="noreferrer" className="mt-2 flex items-center gap-4 p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/50 hover:border-primary-500 hover:bg-primary-50 dark:hover:bg-primary-900/20 transition-all group w-fit sm:pr-8">
                        <div className="w-12 h-12 rounded-xl bg-primary-100 dark:bg-primary-900/40 text-primary-600 flex items-center justify-center group-hover:scale-110 transition-transform">
                            <File size={24} />
                        </div>
                        <div>
                            <p className="font-bold text-slate-800 dark:text-slate-200 group-hover:text-primary-600 dark:group-hover:text-primary-400 transition-colors">تحميل الملف المرفق</p>
                            <p className="text-xs text-slate-500 mt-1 flex items-center gap-1"><Download size={12} /> انقر للتنزيل والمشاهدة</p>
                        </div>
                    </a>
                );
            case 'matrix_text':
                if (Array.isArray(value) && value.length > 0) {
                    let columns = [];
                    try {
                        if (typeof field.options === 'string') {
                            columns = field.options.split('.').map(s => s.trim()).filter(Boolean);
                        } else if (Array.isArray(field.options)) {
                            columns = field.options.join('.').split('.').map(s => s.trim()).filter(Boolean);
                        }
                    } catch (e) { }

                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner overflow-x-auto">
                            <table className="w-full text-right text-sm min-w-[600px]">
                                <thead className="bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                    <tr>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 whitespace-nowrap">اليوم</th>
                                        {columns.map((col, idx) => (
                                            <th key={idx} className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">{col}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                    {value.map((row, rowIdx) => (
                                        <tr key={rowIdx} className="hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                            <td className="px-5 py-4 font-bold text-slate-800 dark:text-slate-200 border-l border-slate-100 dark:border-slate-800/60 whitespace-nowrap">
                                                <span className="bg-slate-200/50 dark:bg-slate-700/50 px-3 py-1.5 rounded-lg">{row.day}</span>
                                            </td>
                                            {columns.map((col, colIdx) => (
                                                <td key={colIdx} className="px-5 py-4 font-semibold text-slate-600 dark:text-slate-400">
                                                    {row[col] || '-'}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    );
                } else if (typeof value === 'object' && value !== null) {
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner">
                            <div className="grid grid-cols-[1fr_2fr] bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">البند / المجال</div>
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">الملاحظات</div>
                            </div>
                            <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                {Object.entries(value).map(([key, val], i) => (
                                    <div key={i} className="grid grid-cols-[1fr_2fr] hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                        <div className="px-5 py-4 font-bold text-slate-800 dark:text-slate-200 border-l border-slate-100 dark:border-slate-800/60">{key}</div>
                                        <div className="px-5 py-4 font-semibold text-slate-600 dark:text-slate-400">{val || '-'}</div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    );
                }
                return <span>-</span>;
            case 'tasks_matrix':
                if (typeof value === 'object' && value !== null) {
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner">
                            <div className="grid grid-cols-[2fr_1fr_2fr] bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">الأعمال</div>
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 text-center border-x border-slate-200/40 dark:border-slate-700/40">الحالة</div>
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">السبب (إن لم ينفذ)</div>
                            </div>
                            <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                {Object.entries(value).map(([key, val], i) => {
                                    const isExecuted = val.status === 'executed';
                                    const isNotExecuted = val.status === 'not_executed';
                                    return (
                                        <div key={i} className="grid grid-cols-[2fr_1fr_2fr] hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                            <div className="px-5 py-4 font-bold text-slate-800 dark:text-slate-200">{key}</div>
                                            <div className="px-5 py-4 flex justify-center items-center border-x border-slate-100 dark:border-slate-800/60">
                                                {isExecuted ? (
                                                    <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 text-xs font-black border border-emerald-200 dark:border-emerald-500/20 shadow-sm shadow-emerald-500/10">
                                                        <CheckCircle size={14} /> نفذ
                                                    </span>
                                                ) : isNotExecuted ? (
                                                    <span className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-rose-100 dark:bg-rose-500/10 text-rose-700 dark:text-rose-400 text-xs font-black border border-rose-200 dark:border-rose-500/20 shadow-sm shadow-rose-500/10">
                                                        <AlertCircle size={14} /> لم ينفذ
                                                    </span>
                                                ) : (
                                                    <span className="text-slate-400 font-bold">-</span>
                                                )}
                                            </div>
                                            <div className="px-5 py-4 font-semibold text-slate-600 dark:text-slate-400">
                                                {isNotExecuted && val.reason ? val.reason : <span className="text-slate-300 dark:text-slate-600">-</span>}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    );
                }
                return <span>-</span>;
            case 'activities_matrix':
                if (Array.isArray(value) && value.length > 0) {
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner overflow-x-auto">
                            <div className="min-w-[600px] grid grid-cols-[1fr_1fr_2fr_3fr] bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 border-l border-slate-200/40 dark:border-slate-700/40">اليوم (الوقت)</div>
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 border-l border-slate-200/40 dark:border-slate-700/40">التأريخ</div>
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 border-l border-slate-200/40 dark:border-slate-700/40">نوع النشاط</div>
                                <div className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">الملاحظات</div>
                            </div>
                            <div className="min-w-[600px] divide-y divide-slate-100 dark:divide-slate-800/60">
                                {value.map((activity, idx) => (
                                    <div key={idx} className="grid grid-cols-[1fr_1fr_2fr_3fr] hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                        <div className="px-5 py-4 font-bold text-slate-600 dark:text-slate-400 border-l border-slate-100 dark:border-slate-800/60">{activity.time || '-'}</div>
                                        <div className="px-5 py-4 font-bold text-slate-600 dark:text-slate-400 border-l border-slate-100 dark:border-slate-800/60">{activity.date || '-'}</div>
                                        <div className="px-5 py-4 font-black text-slate-800 dark:text-slate-200 border-l border-slate-100 dark:border-slate-800/60">{activity.type || '-'}</div>
                                        <div className="px-5 py-4 font-semibold text-slate-600 dark:text-slate-400 whitespace-pre-wrap">{activity.notes || '-'}</div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    );
                }
                return <span className="text-slate-400 font-bold">لا توجد أنشطة مدخلة</span>;
            case 'custom_table': {
                const cols = Array.isArray(field.options) && field.options.length > 0
                    ? field.options
                    : (Array.isArray(value) && value.length > 0 ? Object.keys(value[0] || {}) : []);
                if (Array.isArray(value) && value.length > 0 && cols.length > 0) {
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner overflow-x-auto">
                            <table className="w-full text-right text-sm min-w-[500px]">
                                <thead className="bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                    <tr>
                                        <th className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300 w-12 text-center">م</th>
                                        {cols.map((col, idx) => (
                                            <th key={idx} className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300 whitespace-nowrap">{col}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                    {value.map((row, rIdx) => (
                                        <tr key={rIdx} className="hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                            <td className="px-4 py-3.5 text-center font-bold text-slate-400">{rIdx + 1}</td>
                                            {cols.map((col, cIdx) => (
                                                <td key={cIdx} className="px-4 py-3.5 font-semibold text-slate-700 dark:text-slate-200 whitespace-pre-wrap">{row?.[col] || '-'}</td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    );
                }
                return <span className="text-slate-400 font-bold">لا توجد بيانات مدخلة</span>;
            }
            case 'classroom_visit_form_matrix':
                return <ClassroomVisitFormPrintView value={value} />;
            case 'teacher_status_matrix':
                if (Array.isArray(value) && value.length > 0) {
                    const totalAbsence = value.filter(r => r.absence).length;
                    const totalPermission = value.filter(r => r.permission).length;
                    const totalExit = value.filter(r => r.exit_during_work).length;
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner overflow-x-auto">
                            <table className="w-full text-right text-sm min-w-[600px]">
                                <thead className="bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                    <tr>
                                        <th className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300">اليوم والتاريخ</th>
                                        <th className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300">اسم المعلم</th>
                                        <th className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300 text-center">غياب</th>
                                        <th className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300 text-center">استئذان</th>
                                        <th className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300 text-center">خروج أثناء الدوام المدرسي</th>
                                        <th className="px-4 py-3.5 font-black text-slate-700 dark:text-slate-300">السبب</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                    {value.map((row, idx) => (
                                        <tr key={idx} className="hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                            <td className="px-4 py-3 font-bold text-slate-700 dark:text-slate-300">{row.day_date || '-'}</td>
                                            <td className="px-4 py-3 font-bold text-slate-800 dark:text-white">{row.teacher_name || '-'}</td>
                                            <td className="px-4 py-3 text-center font-black text-rose-600">{row.absence ? '✓' : '-'}</td>
                                            <td className="px-4 py-3 text-center font-black text-amber-600">{row.permission ? '✓' : '-'}</td>
                                            <td className="px-4 py-3 text-center font-black text-indigo-600">{row.exit_during_work ? '✓' : '-'}</td>
                                            <td className="px-4 py-3 font-medium text-slate-600 dark:text-slate-400">{row.reason || '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot className="bg-slate-100/80 dark:bg-slate-800/70 border-t-2 border-slate-200 dark:border-slate-700 font-black text-slate-800 dark:text-white">
                                    <tr>
                                        <td colSpan="2" className="px-4 py-3">الإجمالي</td>
                                        <td className="px-4 py-3 text-center text-rose-600">{totalAbsence}</td>
                                        <td className="px-4 py-3 text-center text-amber-600">{totalPermission}</td>
                                        <td className="px-4 py-3 text-center text-indigo-600">{totalExit}</td>
                                        <td className="px-4 py-3"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    );
                }
                return <span className="text-slate-400 font-bold">لا توجد حالات مدخلة</span>;
            case 'teacher_discipline_matrix':
                if (Array.isArray(value) && value.length > 0) {
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner overflow-x-auto">
                            <table className="w-full text-right text-sm min-w-[600px]">
                                <thead className="bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                    <tr>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">اليوم</th>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">التاريخ</th>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">اسم المعلم</th>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">نوع المشكلة</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                    {value.map((row, idx) => (
                                        <tr key={idx} className="hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                            <td className="px-5 py-3.5 font-bold text-slate-700 dark:text-slate-300">{row.day || '-'}</td>
                                            <td className="px-5 py-3.5 font-bold text-slate-700 dark:text-slate-300">{row.date || '-'}</td>
                                            <td className="px-5 py-3.5 font-bold text-slate-800 dark:text-white">{row.teacher_name || '-'}</td>
                                            <td className="px-5 py-3.5 font-medium text-slate-600 dark:text-slate-400">{row.problem_type || '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    );
                }
                return <span className="text-slate-400 font-bold">لا توجد ملاحظات انضباط مدخلة</span>;
            case 'data_source':
                const sourceData = value || [];
                const options = typeof field.options === 'string' ? JSON.parse(field.options) : (field.options || {});
                const columns = options.columns || [];

                const columnHeaders = {
                    day: 'اليوم',
                    date: 'التاريخ',
                    teacher_name: 'اسم المعلم',
                    visit_type: 'نوع الزيارة',
                    notes: 'الملاحظات والتوصيات',
                    evaluation: 'التقييم',
                    discussed_points: 'نقاط النقاش',
                    employee_name: 'اسم الموظف',
                    violation_type: 'نوع المخالفة',
                    violation_date: 'التاريخ',
                    repetition_level: 'مستوى التكرار',
                    action_taken: 'الإجراء المتخذ',
                    status: 'الحالة',
                    details: 'التفاصيل',
                    attendance_type: 'نوع الحالة',
                    late_minutes: 'مدة التأخير',
                    check_in: 'وقت الحضور',
                    check_out: 'وقت الانصراف',
                    subject_name: 'المادة',
                    grade_name: 'الصف',
                    plan_title: 'عنوان الخطة / الدرس',
                    plan_status: 'مدى المطابقة للخطة',
                    division_name: 'الشعبة',
                    lesson_title: 'عنوان الدرس',
                    homework: 'الواجب',
                    leave_type: 'نوع الإجازة',
                    start_date: 'من تاريخ',
                    end_date: 'إلى تاريخ',
                    days_count: 'المدة',
                    reason: 'السبب',
                    visitor_name: 'اسم الزائر',
                    visitor_relation: 'الجهة / الصفة',
                    student_name: 'اسم الطالب',
                    purpose: 'سبب الزيارة',
                    pledge_text: 'نص التعهد',
                    student_signed: 'توقيع الطالب',
                    parent_signed: 'توقيع ولي الأمر',
                    symptoms: 'الأعراض / الحالة الصحية',
                    period_name: 'الحصة',
                    absent_teacher: 'المعلم الغائب',
                    substitute_teacher: 'المعلم البديل (الاحتياط)',
                    meeting_time: 'الوقت',
                    meeting_title: 'عنوان اللقاء / الاجتماع',
                    meeting_type: 'نوع الاجتماع',
                    participants_count: 'عدد الحاضرين',
                    outcomes: 'أبرز المخرجات',
                    recommendations: 'التوصيات',
                    achievement_type: 'نوع الإنجاز',
                    points: 'النقاط',
                    sat_status: 'السبت (ت/م)',
                    sun_status: 'الأحد (ت/م)',
                    mon_status: 'الإثنين (ت/م)',
                    tue_status: 'الثلاثاء (ت/م)',
                    wed_status: 'الأربعاء (ت/م)',
                    weekly_eval: 'التقييم الأسبوعي',
                    interactive_lessons_count: 'عدد الدروس التفاعلية',
                };

                return (
                    <div className="border border-slate-200 dark:border-slate-700/50 rounded-2xl overflow-hidden shadow-sm">
                        <div className="bg-primary-50 dark:bg-primary-900/10 p-4 border-b border-slate-200 dark:border-slate-700/50 flex items-center gap-3">
                            <div className="w-8 h-8 rounded-lg bg-primary-100 dark:bg-primary-800 text-primary-600 dark:text-primary-400 flex items-center justify-center">
                                <Database size={16} />
                            </div>
                            <div>
                                <h4 className="font-bold text-sm text-slate-800 dark:text-slate-200">بيانات مسحوبة آلياً</h4>
                                <p className="text-xs text-slate-500 dark:text-slate-400">هذه البيانات تم جلبها تلقائياً من النظام بناءً على نشاط الموظف.</p>
                            </div>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="w-full text-right text-sm">
                                <thead className="bg-slate-50/80 dark:bg-slate-800/50 border-b border-slate-200 dark:border-slate-700/50">
                                    <tr>
                                        {columns.map(col => (
                                            <th key={col} className="px-4 py-3 font-bold text-slate-700 dark:text-slate-300">{columnHeaders[col] || col}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60 bg-white dark:bg-slate-900/30">
                                    {sourceData.length > 0 ? sourceData.map((row, idx) => (
                                        <tr key={idx} className="hover:bg-slate-50/50 dark:hover:bg-slate-800/30 transition-colors">
                                            {columns.map(col => (
                                                <td key={col} className="p-3 align-top font-semibold text-slate-700 dark:text-slate-300">
                                                    {row[col] || '-'}
                                                </td>
                                            ))}
                                        </tr>
                                    )) : (
                                        <tr>
                                            <td colSpan={columns.length || 1} className="p-6 text-center text-slate-400 text-sm font-semibold">
                                                لا توجد بيانات متاحة.
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                );
            case 'textarea':
                return (
                    <div className="prose dark:prose-invert max-w-none text-base bg-white dark:bg-[#0f141a] p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm font-medium leading-relaxed">
                        <div dangerouslySetInnerHTML={{ __html: value }} />
                    </div>
                );
            case 'rating':
                return (
                    <div className="flex gap-2 text-2xl">
                        {Array.from({ length: 5 }).map((_, i) => (
                            <span key={i} className={`drop-shadow-sm transition-colors ${i < value ? 'text-amber-400 dark:text-amber-500' : 'text-slate-200 dark:text-slate-800'}`}>
                                ★
                            </span>
                        ))}
                    </div>
                );
            default:
                return <span className="text-slate-800 dark:text-slate-200 font-bold text-base">{value}</span>;
        }
    };

    return (
        <AdminLayout activeMenu="التقارير" user={auth.user}>
            <Head title="تفاصيل التقرير" />

            <div className="py-12" style={{ direction: 'rtl' }}>
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

                    <div className="relative overflow-hidden bg-gradient-to-br from-primary-50/70 via-white to-white dark:from-primary-500/10 dark:via-[#121820]/95 dark:to-[#121820]/95 border border-primary-100 dark:border-primary-500/10 rounded-3xl p-6 md:p-8 mb-8 shadow-sm dark:shadow-none bg-[radial-gradient(#e2e8f0_1px,transparent_1px)] dark:bg-[radial-gradient(#27313f_1px,transparent_1px)] [background-size:20px_20px]">
                        <div className="absolute top-0 right-0 left-0 h-1 bg-gradient-to-r from-primary-500 via-primary-600 to-primary-700" />

                        <div className="absolute inset-0 opacity-10 pointer-events-none overflow-hidden">
                            <svg className="w-full h-full" viewBox="0 0 800 200" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path d="M-50 120 C 150 20, 250 280, 450 120 C 650 -40, 750 220, 950 120" stroke="currentColor" strokeWidth="2.5" className="text-primary-600" />
                                <circle cx="250" cy="90" r="4" className="fill-primary-500" />
                                <circle cx="500" cy="160" r="6" className="fill-primary-400" />
                            </svg>
                        </div>

                        <div className="relative z-10">
                            <div className="flex flex-wrap items-center justify-between gap-4 mb-6">
                                <Link href={auth.user.id === report.submitter_id ? route('hr.reports.my-reports.index') : route('reports.index')} className="inline-flex items-center gap-2 text-sm font-bold text-slate-500 hover:text-primary-600 dark:text-slate-400 dark:hover:text-primary-400 transition-colors bg-white/50 dark:bg-slate-800/50 hover:bg-white dark:hover:bg-slate-700 px-4 py-2 rounded-xl border border-slate-200/50 dark:border-slate-700 backdrop-blur-sm">
                                    <ArrowRight size={16} /> العودة للقائمة
                                </Link>

                                <div className="flex items-center gap-2">
                                    <button
                                        onClick={handleExportExcel}
                                        disabled={isExportingExcel}
                                        className="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/20 transition-all disabled:opacity-50"
                                    >
                                        {isExportingExcel ? <Loader2 size={16} className="animate-spin" /> : <FileSpreadsheet size={16} />}
                                        تصدير Excel
                                    </button>
                                    <button
                                        onClick={handleExportPDF}
                                        disabled={isExportingPDF}
                                        className="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 dark:bg-rose-500/10 dark:text-rose-400 dark:border-rose-500/20 transition-all disabled:opacity-50"
                                    >
                                        {isExportingPDF ? <Loader2 size={16} className="animate-spin" /> : <FileText size={16} />}
                                        تصدير PDF
                                    </button>
                                </div>
                            </div>

                            <div className="flex flex-col md:flex-row md:items-start justify-between gap-6">
                                <div>
                                    <div className="flex items-center gap-3 mb-4">
                                        <span className="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full text-xs font-black uppercase tracking-wider border shadow-sm bg-primary-50 text-primary-700 border-primary-200 dark:bg-primary-900/30 dark:text-primary-400 dark:border-primary-800 shadow-primary-500/10">
                                            <FileText size={14} /> {auth.user.id === report.submitter_id ? 'استعراض التقرير' : 'استعراض وتقييم'}
                                        </span>
                                    </div>
                                    <h1 className="text-3xl md:text-4xl font-black text-slate-900 dark:text-white tracking-tight mb-2 leading-tight">
                                        {auth.user.id === report.submitter_id ? 'تفاصيل التقرير' : 'تفاصيل ومراجعة التقرير'}
                                    </h1>
                                    <p className="text-slate-500 dark:text-slate-400 font-bold text-sm">
                                        {auth.user.id === report.submitter_id ? 'يمكنك استعراض تفاصيل تقريرك وحالة مراجعته' : 'يمكنك مراجعة كافة البيانات المدخلة وتقييم التقرير'}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Report Meta Data (Smart Widgets) */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-5">
                        <div className="bg-white dark:bg-slate-900 p-6 rounded-[2rem] border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md hover:-translate-y-1 transition-all group">
                            <div className="flex items-start gap-5">
                                <div className="p-4 bg-blue-50 dark:bg-blue-900/20 text-blue-600 dark:text-blue-400 rounded-2xl group-hover:scale-110 transition-transform"><User size={24} /></div>
                                <div>
                                    <p className="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mb-1.5">مقدم التقرير</p>
                                    <p className="font-black text-slate-900 dark:text-white text-sm line-clamp-1">{report.submitter?.name}</p>
                                </div>
                            </div>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-6 rounded-[2rem] border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md hover:-translate-y-1 transition-all group">
                            <div className="flex items-start gap-5">
                                <div className="p-4 bg-purple-50 dark:bg-purple-900/20 text-purple-600 dark:text-purple-400 rounded-2xl group-hover:scale-110 transition-transform"><Briefcase size={24} /></div>
                                <div>
                                    <p className="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mb-1.5">الدرجة الوظيفية</p>
                                    <p className="font-black text-slate-900 dark:text-white text-sm line-clamp-1">{report.submitter?.employee?.job_grade?.name || '-'}</p>
                                </div>
                            </div>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-6 rounded-[2rem] border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md hover:-translate-y-1 transition-all group">
                            <div className="flex items-start gap-5">
                                <div className="p-4 bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600 dark:text-emerald-400 rounded-2xl group-hover:scale-110 transition-transform"><Calendar size={24} /></div>
                                <div>
                                    <p className="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mb-1.5">تاريخ التقديم</p>
                                    <p className="font-black text-slate-900 dark:text-white text-sm">{new Date(report.created_at).toLocaleDateString('ar-EG')}</p>
                                </div>
                            </div>
                        </div>
                        <div className="bg-white dark:bg-slate-900 p-6 rounded-[2rem] border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md hover:-translate-y-1 transition-all group">
                            <div className="flex items-start gap-5">
                                <div className="p-4 bg-amber-50 dark:bg-amber-900/20 text-amber-600 dark:text-amber-400 rounded-2xl group-hover:scale-110 transition-transform"><FileText size={24} /></div>
                                <div>
                                    <p className="text-xs font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mb-1.5">اسم القالب</p>
                                    <p className="font-black text-slate-900 dark:text-white text-sm line-clamp-1">{report.template?.name}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {/* Report Data */}
                    <div className="bg-white dark:bg-slate-900 rounded-[2.5rem] border border-slate-100 dark:border-slate-800 shadow-xl overflow-hidden relative">
                        <div className="absolute top-0 right-0 w-full h-1 bg-gradient-to-r from-primary-500 to-indigo-500" />

                        <div className="p-6 md:p-10 border-b border-slate-100 dark:border-slate-800/50 bg-slate-50/50 dark:bg-slate-800/30 flex items-center gap-3">
                            <FileText className="text-primary-500" size={24} />
                            <h3 className="text-xl font-black text-slate-900 dark:text-white">تفاصيل التقرير المدخلة</h3>
                        </div>
                        {isDisciplinaryCouncil ? (
                            <div className="p-4 md:p-8 bg-slate-100/70 dark:bg-slate-950/60 overflow-x-auto">
                                <DisciplinaryCouncilReportSheet
                                    template={report.template}
                                    data={report.data}
                                    report={report}
                                />
                            </div>
                        ) : (
                            <div className="p-6 md:p-10 space-y-8">
                                {report.template?.fields?.sort((a, b) => a.order - b.order).map((field, idx) => (
                                    <div key={field.id} className="relative group/field border-b border-slate-100 dark:border-slate-800/50 pb-8 last:border-0 last:pb-0">
                                        <div className="flex gap-4">
                                            <div className="w-10 h-10 rounded-xl bg-slate-50 dark:bg-slate-800 text-slate-400 dark:text-slate-500 flex items-center justify-center shrink-0 font-bold text-sm mt-0.5 border border-slate-200/60 dark:border-slate-700">
                                                {idx + 1}
                                            </div>
                                            <div className="flex-1 w-full overflow-hidden">
                                                <h4 className="text-base font-black text-slate-900 dark:text-slate-200 mb-4">{field.name}</h4>
                                                <div className="overflow-x-auto w-full">
                                                    {renderFieldValue(field, report.data ? report.data[field.name] : null)}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Manager Review Action */}
                    {(report.reviewer_id === null || report.status === 'pending') && auth.user.id !== report.submitter_id ? (
                        <div className="bg-white dark:bg-slate-900 rounded-[2.5rem] border border-primary-200 dark:border-primary-900/50 shadow-2xl shadow-primary-500/10 overflow-hidden relative">
                            <div className="absolute top-0 right-0 w-full h-1.5 bg-gradient-to-r from-primary-500 via-indigo-500 to-purple-500"></div>
                            <div className="p-6 md:p-10 border-b border-slate-100 dark:border-slate-800/50 flex items-center gap-3">
                                <AlertCircle className="text-primary-500" size={24} />
                                <h3 className="text-xl font-black text-slate-900 dark:text-white">إجراءات المراجعة (للمدير)</h3>
                            </div>
                            <div className="p-6 md:p-10">
                                <form onSubmit={handleSubmit} className="space-y-8">
                                    <div>
                                        <label className="block text-base font-black text-slate-900 dark:text-slate-200 mb-4">قرار المراجعة <span className="text-rose-500">*</span></label>
                                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                            <label className={`relative flex items-center gap-3 p-5 rounded-2xl border-2 cursor-pointer transition-all ${data.status === 'reviewed' ? 'bg-emerald-50 dark:bg-emerald-900/20 border-emerald-500 text-emerald-800 dark:text-emerald-400 shadow-md shadow-emerald-500/10' : 'bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-emerald-300 dark:hover:border-emerald-700'}`}>
                                                <input
                                                    type="radio"
                                                    name="status"
                                                    value="reviewed"
                                                    checked={data.status === 'reviewed'}
                                                    onChange={e => setData('status', e.target.value)}
                                                    className="w-5 h-5 text-emerald-600 focus:ring-emerald-500 border-slate-300 dark:border-slate-600"
                                                />
                                                <span className="font-bold flex items-center gap-2 text-base"><CheckCircle size={20} className={data.status === 'reviewed' ? 'text-emerald-500' : 'text-slate-400'} /> اعتماد التقرير</span>
                                            </label>

                                            <label className={`relative flex items-center gap-3 p-5 rounded-2xl border-2 cursor-pointer transition-all ${data.status === 'returned' ? 'bg-rose-50 dark:bg-rose-900/20 border-rose-500 text-rose-800 dark:text-rose-400 shadow-md shadow-rose-500/10' : 'bg-slate-50 dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:border-rose-300 dark:hover:border-rose-700'}`}>
                                                <input
                                                    type="radio"
                                                    name="status"
                                                    value="returned"
                                                    checked={data.status === 'returned'}
                                                    onChange={e => setData('status', e.target.value)}
                                                    className="w-5 h-5 text-rose-600 focus:ring-rose-500 border-slate-300 dark:border-slate-600"
                                                />
                                                <span className="font-bold flex items-center gap-2 text-base"><CornerUpLeft size={20} className={data.status === 'returned' ? 'text-rose-500' : 'text-slate-400'} /> إعادة التقرير للموظف</span>
                                            </label>
                                        </div>
                                    </div>

                                    <div>
                                        <label className="block text-base font-black text-slate-900 dark:text-slate-200 mb-3">ملاحظات المدير <span className="text-slate-400 font-normal text-sm">(اختياري)</span></label>
                                        <textarea
                                            value={data.manager_notes}
                                            onChange={e => setData('manager_notes', e.target.value)}
                                            className="w-full bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-800 rounded-2xl px-5 py-4 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 outline-none transition-all shadow-inner font-semibold dark:text-white"
                                            rows="4"
                                            placeholder="اكتب ملاحظاتك وأسباب إعادة التقرير (إن وجدت) هنا..."
                                        ></textarea>
                                    </div>

                                    <div className="flex flex-col sm:flex-row justify-end gap-3 pt-4">
                                        <button
                                            type="submit"
                                            disabled={processing}
                                            className="w-full sm:w-auto px-10 py-4 rounded-2xl font-black bg-gradient-to-r from-primary-600 to-primary-500 hover:from-primary-500 hover:to-primary-400 text-white shadow-lg shadow-primary-500/25 hover:shadow-primary-500/40 transition-all flex items-center justify-center gap-2.5 disabled:opacity-50 hover:-translate-y-0.5 active:scale-95 text-lg"
                                        >
                                            حفظ التقييم وإرسال
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    ) : (
                        <div className="bg-white dark:bg-slate-900 rounded-[2.5rem] border border-slate-200/50 dark:border-slate-800 shadow-xl overflow-hidden">
                            <div className="p-6 md:p-8 border-b border-slate-100 dark:border-slate-800/50 flex items-center gap-3 bg-slate-50/50 dark:bg-slate-800/30">
                                <CheckCircle className="text-emerald-500" size={24} />
                                <h3 className="text-xl font-black text-slate-900 dark:text-white">حالة ونتيجة المراجعة</h3>
                            </div>

                            <div className="p-6 md:p-8 space-y-6">
                                <div className="flex items-center gap-4 bg-slate-50 dark:bg-slate-800/50 p-5 rounded-2xl border border-slate-100 dark:border-slate-800/60 shadow-sm">
                                    <span className="text-base font-bold text-slate-600 dark:text-slate-400">حالة التقرير:</span>
                                    {report.status === 'reviewed' ? (
                                        <span className="bg-emerald-100 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-400 px-4 py-1.5 rounded-full text-sm font-black border border-emerald-200 dark:border-emerald-500/20 flex items-center gap-1.5"><CheckCircle size={16} /> تم الاعتماد</span>
                                    ) : report.status === 'returned' ? (
                                        <span className="bg-rose-100 dark:bg-rose-500/10 text-rose-700 dark:text-rose-400 px-4 py-1.5 rounded-full text-sm font-black border border-rose-200 dark:border-rose-500/20 flex items-center gap-1.5"><CornerUpLeft size={16} /> مُعاد للتعديل</span>
                                    ) : (
                                        <span className="bg-yellow-100 dark:bg-yellow-500/10 text-yellow-700 dark:text-yellow-400 px-4 py-1.5 rounded-full text-sm font-black border border-yellow-200 dark:border-yellow-500/20 flex items-center gap-1.5"><Clock size={16} /> قيد المراجعة</span>
                                    )}
                                </div>

                                {report.manager_notes && (
                                    <div className="bg-slate-50 dark:bg-slate-800/50 p-6 rounded-2xl border border-slate-100 dark:border-slate-800/60 shadow-sm">
                                        <span className="text-base font-bold text-slate-800 dark:text-white mb-3 flex items-center gap-2"><User size={18} className="text-slate-400" /> ملاحظات الموجه / المدير:</span>
                                        <div className="bg-white dark:bg-slate-900/50 p-5 rounded-xl border border-slate-200 dark:border-slate-700 text-base text-slate-700 dark:text-slate-300 leading-relaxed shadow-inner font-medium">
                                            {report.manager_notes}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                </div>
            </div>

            {/* ==================== PRINTABLE PDF LAYOUT ==================== */}
            {/* Hidden on screen via positioning behind the main content. Revealed in print via @media print. */}
            <div id="printable-report-wrapper" className="print-only-wrapper">
                <div id="printable-report" style={{ background: '#fff', color: '#1e293b', direction: 'rtl', fontFamily: 'Tajawal, "Segoe UI", Arial, sans-serif', position: 'relative', width: '210mm', minHeight: '297mm', boxSizing: 'border-box' }}>
                    {isDisciplinaryCouncil ? (
                        <DisciplinaryCouncilReportSheet
                            template={report.template}
                            data={report.data}
                            report={report}
                            isPrint={true}
                        />
                    ) : (
                        <>
                            {/* ─── TOP BRAND BAR ─── */}
                            <div style={{ display: 'flex', height: '6px' }}>
                                <div style={{ flex: 1, background: '#6B9D1F' }} />
                                <div style={{ flex: 1, background: '#E2202C' }} />
                                <div style={{ flex: 1, background: '#2D2D2D' }} />
                            </div>

                            {/* ─── WATERMARK ─── */}
                            <div style={{ position: 'absolute', top: '50%', left: '50%', transform: 'translate(-50%, -50%)', opacity: 0.03, pointerEvents: 'none', zIndex: 0 }}>
                                <img src="/images/school_logo.png" alt="" loading="eager" style={{ width: '400px', height: '400px', objectFit: 'contain' }} />
                            </div>

                            {/* ─── MAIN CONTENT ─── */}
                            <div style={{ position: 'relative', zIndex: 1, padding: '0 36px' }}>

                                {/* ══════════ HEADER ══════════ */}
                                <table style={{ width: '100%', borderCollapse: 'collapse', borderBottom: '3px solid #6B9D1F', marginBottom: '0' }}>
                                    <tbody>
                                        <tr>
                                            <td style={{ padding: '28px 0 20px 0', verticalAlign: 'middle', width: '110px' }}>
                                                <img src="/images/school_logo.png" alt="مدارس القيم الأهلية" loading="eager"
                                                    style={{ width: '90px', height: '90px', objectFit: 'contain', display: 'block' }} />
                                            </td>
                                            <td style={{ padding: '28px 16px 20px 0', verticalAlign: 'middle' }}>
                                                <div style={{ fontSize: '11px', fontWeight: 700, color: '#6B9D1F', letterSpacing: '2px', textTransform: 'uppercase', marginBottom: '4px' }}>ALQIAM CIVIL SCHOOLS</div>
                                                <div style={{ fontSize: '26px', fontWeight: 900, color: '#1e293b', lineHeight: 1.3, marginBottom: '2px' }}>التقرير الإداري</div>
                                                <div style={{ fontSize: '16px', fontWeight: 600, color: '#64748b' }}>{report.template?.name}</div>
                                            </td>
                                            <td style={{ padding: '28px 0 20px 0', verticalAlign: 'middle', textAlign: 'left', width: '200px' }}>
                                                <div style={{ background: '#f8fafc', border: '1px solid #e2e8f0', borderRadius: '8px', padding: '12px 16px', textAlign: 'center' }}>
                                                    <div style={{ fontSize: '9px', fontWeight: 700, color: '#94a3b8', letterSpacing: '1.5px', textTransform: 'uppercase', marginBottom: '4px' }}>الرقم المرجعي</div>
                                                    <div style={{ fontSize: '16px', fontWeight: 900, color: '#1e293b', fontFamily: '"Courier New", monospace', letterSpacing: '1px' }}>
                                                        REF-{report.id.toString().padStart(6, '0')}
                                                    </div>
                                                    <div style={{ fontSize: '10px', color: '#94a3b8', marginTop: '4px' }}>
                                                        {new Date().toLocaleDateString('ar-EG', { year: 'numeric', month: 'long', day: 'numeric' })}
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>

                                {/* ══════════ METADATA ══════════ */}
                                <table style={{ width: '100%', borderCollapse: 'collapse', margin: '20px 0', border: '1px solid #e2e8f0', borderRadius: '8px', overflow: 'hidden' }}>
                                    <tbody>
                                        <tr>
                                            <td style={{ padding: '14px 18px', background: '#f8fafc', borderLeft: '1px solid #e2e8f0', width: '25%' }}>
                                                <div style={{ fontSize: '9px', fontWeight: 700, color: '#94a3b8', letterSpacing: '1px', marginBottom: '4px' }}>مُقدّم التقرير</div>
                                                <div style={{ fontSize: '14px', fontWeight: 800, color: '#1e293b' }}>{report.submitter?.name || '-'}</div>
                                            </td>
                                            <td style={{ padding: '14px 18px', background: '#ffffff', borderLeft: '1px solid #e2e8f0', width: '25%' }}>
                                                <div style={{ fontSize: '9px', fontWeight: 700, color: '#94a3b8', letterSpacing: '1px', marginBottom: '4px' }}>الدرجة الوظيفية</div>
                                                <div style={{ fontSize: '14px', fontWeight: 800, color: '#1e293b' }}>{report.submitter?.employee?.job_grade?.name || '-'}</div>
                                            </td>
                                            <td style={{ padding: '14px 18px', background: '#f8fafc', borderLeft: '1px solid #e2e8f0', width: '25%' }}>
                                                <div style={{ fontSize: '9px', fontWeight: 700, color: '#94a3b8', letterSpacing: '1px', marginBottom: '4px' }}>تاريخ التقديم</div>
                                                <div style={{ fontSize: '14px', fontWeight: 800, color: '#1e293b' }}>{new Date(report.created_at).toLocaleDateString('ar-EG')}</div>
                                            </td>
                                            <td style={{ padding: '14px 18px', background: '#ffffff', width: '25%' }}>
                                                <div style={{ fontSize: '9px', fontWeight: 700, color: '#94a3b8', letterSpacing: '1px', marginBottom: '4px' }}>حالة الاعتماد</div>
                                                <div style={{ fontSize: '14px', fontWeight: 900, color: report.status === 'reviewed' ? '#16a34a' : (report.status === 'returned' ? '#dc2626' : '#d97706') }}>
                                                    {report.status === 'reviewed' ? '✓ مُعتمد رسمياً' : (report.status === 'returned' ? '✗ مُعاد' : '⏳ قيد المراجعة')}
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>

                                {/* ══════════ SECTION DIVIDER ══════════ */}
                                <table style={{ width: '100%', borderCollapse: 'collapse', margin: '24px 0 12px 0' }}>
                                    <tbody>
                                        <tr>
                                            <td style={{ width: '4px', verticalAlign: 'middle' }}>
                                                <div style={{ width: '4px', height: '20px', background: '#6B9D1F', borderRadius: '2px' }} />
                                            </td>
                                            <td style={{ padding: '0 10px', verticalAlign: 'middle', whiteSpace: 'nowrap' }}>
                                                <span style={{ fontSize: '14px', fontWeight: 900, color: '#475569' }}>محتوى التقرير</span>
                                            </td>
                                            <td style={{ verticalAlign: 'middle', width: '100%' }}>
                                                <div style={{ height: '1px', background: '#e2e8f0' }} />
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>

                                {/* ══════════ REPORT FIELDS ══════════ */}
                                {report.template?.fields?.sort((a, b) => a.order - b.order).map((field, idx) => (
                                    <div key={field.id} style={{ marginBottom: '22px', pageBreakInside: 'avoid' }}>
                                        {/* Field Title */}
                                        <table style={{ width: '100%', borderCollapse: 'collapse', marginBottom: '8px' }}>
                                            <tbody>
                                                <tr>
                                                    <td style={{ width: '26px', verticalAlign: 'middle', paddingLeft: '8px' }}>
                                                        <div style={{ width: '26px', height: '26px', borderRadius: '6px', background: '#6B9D1F', color: '#fff', fontSize: '12px', fontWeight: 900, textAlign: 'center', lineHeight: '26px' }}>
                                                            {idx + 1}
                                                        </div>
                                                    </td>
                                                    <td style={{ verticalAlign: 'middle', paddingRight: '4px' }}>
                                                        <span style={{ fontSize: '15px', fontWeight: 800, color: '#1e293b' }}>{field.name}</span>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        {/* Field Value */}
                                        <div style={{ padding: '10px 18px', borderRight: '3px solid #6B9D1F', background: '#fafbfc', borderRadius: '0 6px 6px 0', fontSize: '13px', lineHeight: 1.8, color: '#334155' }} className="printable-field-content">
                                            {renderFieldValue(field, report.data ? report.data[field.name] : null)}
                                        </div>
                                    </div>
                                ))}

                                {/* ══════════ SIGNATURES ══════════ */}
                                <table style={{ width: '100%', borderCollapse: 'collapse', marginTop: '40px', borderTop: '2px solid #e2e8f0', pageBreakInside: 'avoid' }}>
                                    <tbody>
                                        <tr>
                                            <td style={{ width: '50%', padding: '30px 20px 20px 20px', textAlign: 'center', verticalAlign: 'top' }}>
                                                <div style={{ fontSize: '12px', fontWeight: 700, color: '#64748b', marginBottom: '40px' }}>توقيع مُعدّ التقرير</div>
                                                <div style={{ fontSize: '15px', fontWeight: 900, color: '#1e293b', borderBottom: '2px solid #cbd5e1', paddingBottom: '6px', display: 'inline-block', minWidth: '200px' }}>
                                                    {report.submitter?.name}
                                                </div>
                                            </td>
                                            <td style={{ width: '50%', padding: '30px 20px 20px 20px', textAlign: 'center', verticalAlign: 'top', borderRight: '1px solid #e2e8f0' }}>
                                                <div style={{ fontSize: '12px', fontWeight: 700, color: '#64748b', marginBottom: '40px' }}>اعتماد الموجه / مدير المدرسة</div>
                                                <div style={{ fontSize: '15px', fontWeight: 900, color: '#1e293b', borderBottom: '2px solid #cbd5e1', paddingBottom: '6px', display: 'inline-block', minWidth: '200px' }}>
                                                    {report.reviewer ? report.reviewer.name : '..................................'}
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>

                                {/* ══════════ FOOTER ══════════ */}
                                <table style={{ width: '100%', borderCollapse: 'collapse', marginTop: '32px', borderTop: '1px solid #e2e8f0', pageBreakInside: 'avoid' }}>
                                    <tbody>
                                        <tr>
                                            <td style={{ padding: '12px 0', fontSize: '9px', color: '#94a3b8', lineHeight: 1.6, verticalAlign: 'middle' }}>
                                                وثيقة إدارية مُصدرة إلكترونياً من نظام المدرسة الذكية — مدارس القيم الأهلية. لا يحتاج هذا المستند إلى توقيع حي في حال اعتماده من خلال النظام.
                                            </td>
                                            <td style={{ padding: '12px 0', textAlign: 'left', width: '50px', verticalAlign: 'middle' }}>
                                                <img src="/images/school_logo.png" alt="" loading="eager" style={{ width: '36px', height: '36px', objectFit: 'contain', opacity: 0.25 }} />
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            {/* ─── BOTTOM BRAND BAR ─── */}
                            <div style={{ display: 'flex', height: '4px', position: 'absolute', bottom: 0, left: 0, right: 0 }}>
                                <div style={{ flex: 1, background: '#6B9D1F' }} />
                                <div style={{ flex: 1, background: '#E2202C' }} />
                                <div style={{ flex: 1, background: '#2D2D2D' }} />
                            </div>
                        </>
                    )}
                </div>
            </div>

            {/* ==================== PRINT CSS ==================== */}
            <style>{`
                /* Hide from screen but keep in DOM so images preload */
                .print-only-wrapper {
                    position: fixed;
                    top: 0;
                    left: 0;
                    width: 100%;
                    height: 100vh;
                    z-index: -9999;
                    opacity: 0.001;
                    pointer-events: none;
                    overflow: hidden;
                }

                @media print {
                    @page { size: A4; margin: 0; }
                    body > *,
                    body * { visibility: hidden !important; }
                    #printable-report-wrapper,
                    #printable-report-wrapper * {
                        visibility: visible !important;
                    }
                    #printable-report-wrapper {
                        position: absolute !important;
                        left: 0 !important; top: 0 !important;
                        width: 100% !important;
                        height: auto !important;
                        overflow: visible !important;
                        z-index: 99999 !important;
                        opacity: 1 !important;
                        pointer-events: auto !important;
                    }
                    #printable-report {
                        width: 100% !important;
                        min-height: auto !important;
                    }
                    #printable-report table {
                        border-collapse: collapse !important;
                    }
                    #printable-report th {
                        background-color: #f1f5f9 !important;
                        color: #0f172a !important;
                        font-weight: 800 !important;
                        border: 1px solid #cbd5e1 !important;
                        padding: 8px 12px !important;
                        text-align: right !important;
                        font-size: 12px !important;
                    }
                    #printable-report td {
                        font-size: 12px !important;
                    }
                    #printable-report .printable-field-content table td {
                        border: 1px solid #e2e8f0 !important;
                        padding: 8px 12px !important;
                        color: #334155 !important;
                    }
                    #printable-report .printable-field-content table tr:nth-child(even) td {
                        background-color: #f8fafc !important;
                    }
                    * {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                    .page-break-inside-avoid {
                        page-break-inside: avoid;
                    }
                }
            `}</style>

        </AdminLayout>
    );
}
