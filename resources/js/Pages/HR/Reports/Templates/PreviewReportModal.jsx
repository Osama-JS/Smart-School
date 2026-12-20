import React, { useState, useEffect } from 'react';
import { X, CheckCircle, FileText, Image as ImageIcon, File, Calendar as CalendarIcon, Clock, Database, CalendarRange, Star } from 'lucide-react';
import RichTextEditor from '@/Components/RichTextEditor';
import { ClassroomVisitFormPrintView, createInitialClassroomVisitFormData } from '@/Components/Reports/ClassroomVisitFormMatrix';
import DisciplinaryCouncilReportSheet, { isDisciplinaryCouncilTemplate, getDisciplinaryCouncilMockData } from '@/Components/Reports/DisciplinaryCouncilReportView';

export default function PreviewReportModal({ template, onClose }) {
    
    const parseMatrixOptions = (options) => {
        if (!options) return [];
        if (typeof options === 'string') return options.split('.').map(s => s.trim()).filter(Boolean);
        if (Array.isArray(options)) {
             return options.join('.').split('.').map(s => s.trim()).filter(Boolean);
        }
        return [];
    };

    const [data, setData] = useState({});

    useEffect(() => {
        if (!template || !template.fields) return;
        const mockData = isDisciplinaryCouncilTemplate(template)
            ? getDisciplinaryCouncilMockData(template.fields)
            : {};
        template.fields.forEach(field => {
            if (mockData[field.name] !== undefined && mockData[field.name] !== '') {
                return;
            }
            if (field.type === 'matrix_text') {
                mockData[field.name] = [];
                const opts = parseMatrixOptions(field.options);
                const days = Array.isArray(template.working_days) && template.working_days.length > 0 
                    ? template.working_days 
                    : ['السبت', 'الأحد', 'الإثنين', 'الثلاثاء', 'الأربعاء'];
                
                days.forEach(day => {
                    const row = { day: day };
                    opts.forEach(opt => {
                        row[opt] = 'تمت مراجعة البند والتأكد منه.';
                    });
                    mockData[field.name].push(row);
                });
            } else if (field.type === 'tasks_matrix') {
                mockData[field.name] = {};
                const opts = parseMatrixOptions(field.options);
                opts.forEach((opt, idx) => {
                    mockData[field.name][opt] = { 
                        status: idx % 2 === 0 ? 'executed' : 'not_executed', 
                        reason: idx % 2 === 0 ? '' : 'نقص في الموارد المتاحة' 
                    };
                });
            } else if (field.type === 'activities_matrix') {
                mockData[field.name] = [
                    { time: '08:30 AM', date: '2026-07-20', type: 'اجتماع صباحي', notes: 'تمت مناقشة خطة العمل الأسبوعية' },
                    { time: '12:00 PM', date: '2026-07-21', type: 'ورشة عمل', notes: 'تدريب الفريق على النظام الجديد' }
                ];
            } else if (field.type === 'custom_table') {
                const cols = Array.isArray(field.options) ? field.options : [];
                const r1 = {}; const r2 = {};
                cols.forEach((c, i) => {
                    r1[c] = `بيان تجريبي ${i + 1}`;
                    r2[c] = `تفصيل تجريبي ${i + 1}`;
                });
                mockData[field.name] = cols.length > 0 ? [r1, r2] : [];
            } else if (field.type === 'teacher_status_matrix') {
                mockData[field.name] = [
                    { day_date: '2026-07-20', teacher_name: 'أحمد علي', absence: true, permission: false, exit_during_work: false, reason: 'ظرف صحي طارئ' },
                    { day_date: '2026-07-21', teacher_name: 'عمر خالد', absence: false, permission: true, exit_during_work: false, reason: 'موعد رسمي' }
                ];
            } else if (field.type === 'teacher_discipline_matrix') {
                mockData[field.name] = [
                    { day: 'الإثنين', date: '2026-07-20', teacher_name: 'أحمد علي', problem_type: 'تأخر عن الطابور الصباحي' }
                ];
            } else if (field.type === 'classroom_visit_form_matrix') {
                mockData[field.name] = createInitialClassroomVisitFormData(true);
            } else if (field.type === 'checkbox') {
                mockData[field.name] = true;
            } else if (field.type === 'data_source') {
                mockData[field.name] = [
                    { id: 1, day: 'الإثنين', date: '2026-07-20', teacher_name: 'أحمد علي', visit_type: 'توجيهية', evaluation: 'ممتاز', discussed_points: 'تطوير الوسائل التعليمية', notes: 'يتمتع المعلم بأسلوب رائع' },
                    { id: 2, day: 'الثلاثاء', date: '2026-07-21', teacher_name: 'عمر خالد', visit_type: 'تقييم', evaluation: 'جيد', discussed_points: 'إدارة وقت الحصة', notes: 'يحتاج إلى تحسين في تقسيم الوقت' }
                ];
            } else if (field.type === 'text') {
                mockData[field.name] = 'قيمة نصية تجريبية كمثال';
            } else if (field.type === 'textarea') {
                mockData[field.name] = '<p>هذا <strong>نص تجريبي</strong> يعرض شكل التقرير النهائي. يمكن للمستخدم إدخال تفاصيل وشروحات طويلة هنا.</p>';
            } else if (field.type === 'number') {
                mockData[field.name] = '42';
            } else if (field.type === 'date') {
                mockData[field.name] = '2026-07-20';
            } else if (field.type === 'time') {
                mockData[field.name] = '10:00 AM';
            } else if (field.type === 'rating') {
                mockData[field.name] = 4;
            } else if (field.type === 'select') {
                const opts = parseMatrixOptions(field.options);
                mockData[field.name] = opts.length > 0 ? opts[0] : 'خيار محدد تجريبي';
            } else if (field.type === 'file' || field.type === 'image') {
                mockData[field.name] = 'example_file_path';
            } else {
                mockData[field.name] = 'بيانات افتراضية';
            }
        });
        setData(mockData);
    }, [template]);

    const renderFieldValue = (field, value) => {
        if (field.type !== 'data_source' && (value === null || value === undefined || value === '')) {
            return <span className="text-slate-400 italic">لم يتم إدخال قيمة</span>;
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
                    <div className="mt-2 flex items-center gap-4 p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/50 w-fit">
                        <div className="w-12 h-12 rounded-xl bg-primary-100 dark:bg-primary-900/40 text-primary-600 flex items-center justify-center">
                            <ImageIcon size={24} />
                        </div>
                        <div>
                            <p className="font-bold text-slate-800 dark:text-slate-200">صورة مرفقة.png</p>
                            <p className="text-xs text-slate-500 mt-1">هذه معاينة فقط</p>
                        </div>
                    </div>
                );
            case 'file':
                return (
                    <div className="mt-2 flex items-center gap-4 p-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/50 w-fit">
                        <div className="w-12 h-12 rounded-xl bg-primary-100 dark:bg-primary-900/40 text-primary-600 flex items-center justify-center">
                            <File size={24} />
                        </div>
                        <div>
                            <p className="font-bold text-slate-800 dark:text-slate-200">ملف_مرفق.pdf</p>
                            <p className="text-xs text-slate-500 mt-1">هذه معاينة فقط</p>
                        </div>
                    </div>
                );
            case 'textarea':
                return (
                    <div className="prose prose-sm dark:prose-invert max-w-none text-slate-700 dark:text-slate-300 border-l-2 border-primary-500 pl-4 py-1" dangerouslySetInnerHTML={{ __html: value }} />
                );
            case 'rating':
                return (
                    <div className="flex gap-1">
                        {[1, 2, 3, 4, 5].map(star => (
                            <Star key={star} size={20} className={value >= star ? "text-yellow-400 fill-yellow-400" : "text-slate-200 dark:text-slate-700"} />
                        ))}
                    </div>
                );
            case 'matrix_text':
                if (Array.isArray(value) && value.length > 0) {
                    let columns = [];
                    try {
                        if (typeof field.options === 'string') columns = field.options.split('.').map(s => s.trim()).filter(Boolean);
                        else if (Array.isArray(field.options)) columns = field.options.join('.').split('.').map(s => s.trim()).filter(Boolean);
                    } catch (e) {}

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
                }
                return <span className="text-slate-400 italic">لا توجد بيانات</span>;
                
            case 'tasks_matrix':
                if (typeof value === 'object' && value !== null) {
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner">
                            <div className="grid grid-cols-[1fr_2fr] bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                <div className="px-5 py-3 font-black text-slate-700 dark:text-slate-300">المهام / الأعمال</div>
                                <div className="px-5 py-3 font-black text-slate-700 dark:text-slate-300">التفاصيل والسبب</div>
                            </div>
                            <div className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                {Object.entries(value).map(([task, details], idx) => (
                                    <div key={idx} className="grid grid-cols-[1fr_2fr] hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                        <div className="px-5 py-4 font-bold text-slate-800 dark:text-slate-200 border-l border-slate-100 dark:border-slate-800/60 flex items-center">
                                            {task}
                                        </div>
                                        <div className="px-5 py-4">
                                            {details.status === 'executed' ? (
                                                <div className="flex items-center gap-2 text-emerald-600 dark:text-emerald-400 font-bold bg-emerald-50 dark:bg-emerald-500/10 w-fit px-3 py-1.5 rounded-lg">
                                                    <CheckCircle size={16} /> تم التنفيذ
                                                </div>
                                            ) : (
                                                <div>
                                                    <div className="flex items-center gap-2 text-rose-600 dark:text-rose-400 font-bold bg-rose-50 dark:bg-rose-500/10 w-fit px-3 py-1.5 rounded-lg mb-2">
                                                        <X size={16} /> لم ينفذ
                                                    </div>
                                                    {details.reason && (
                                                        <div className="text-sm font-semibold text-slate-600 dark:text-slate-400 bg-slate-50 dark:bg-slate-800/50 p-3 rounded-lg border border-slate-100 dark:border-slate-800/80">
                                                            <span className="text-slate-400 dark:text-slate-500 mb-1 block text-xs uppercase tracking-wider">السبب:</span>
                                                            {details.reason}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    );
                }
                return <span className="text-slate-400 italic">لا توجد بيانات</span>;
                
            case 'activities_matrix':
                if (Array.isArray(value) && value.length > 0) {
                    return (
                        <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner overflow-x-auto">
                            <table className="w-full text-right text-sm min-w-[600px]">
                                <thead className="bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                    <tr>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 w-32">التاريخ</th>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 w-32">الوقت</th>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300 w-1/3">نوع النشاط</th>
                                        <th className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">الملاحظات</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                    {value.map((activity, idx) => (
                                        <tr key={idx} className="hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                            <td className="px-5 py-4 font-bold text-slate-800 dark:text-slate-200 whitespace-nowrap">
                                                <div className="flex items-center gap-2"><CalendarIcon size={14} className="text-slate-400" />{activity.date || '-'}</div>
                                            </td>
                                            <td className="px-5 py-4 font-bold text-slate-600 dark:text-slate-300 whitespace-nowrap">
                                                <div className="flex items-center gap-2"><Clock size={14} className="text-slate-400" />{activity.time || '-'}</div>
                                            </td>
                                            <td className="px-5 py-4 font-semibold text-slate-700 dark:text-slate-200">{activity.type || '-'}</td>
                                            <td className="px-5 py-4 font-medium text-slate-500 dark:text-slate-400">{activity.notes || '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    );
                }
                return <span className="text-slate-400 italic">لا توجد بيانات</span>;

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
                return <span className="text-slate-400 italic">لا توجد بيانات</span>;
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
                                        <tr key={idx}>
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
                return <span className="text-slate-400 italic">لا توجد بيانات</span>;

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
                                        <tr key={idx}>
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
                return <span className="text-slate-400 italic">لا توجد بيانات</span>;
                
            case 'data_source': {
                const source = field.options?.source;
                const columns = Array.isArray(field.options?.columns) ? field.options.columns : [];
                
                const labelsDict = {
                    day: 'اليوم', date: 'التاريخ', teacher_name: 'اسم المعلم', visit_type: 'نوع الزيارة', notes: 'الملاحظات', evaluation: 'التقييم',
                    employee_name: 'اسم الموظف', violation_type: 'نوع المخالفة', violation_date: 'التاريخ', repetition_level: 'مستوى التكرار', action_taken: 'الإجراء', status: 'الحالة', details: 'التفاصيل',
                    attendance_type: 'حالة الدوام', late_minutes: 'دقائق التأخر', check_in: 'وقت الحضور', check_out: 'وقت الانصراف',
                    subject_name: 'المادة', grade_name: 'الصف', plan_title: 'عنوان الخطة / الموضوع', plan_status: 'حالة الخطة',
                    division_name: 'الشعبة', lesson_title: 'عنوان الدرس', homework: 'الواجب',
                    leave_type: 'نوع الإجازة', start_date: 'تاريخ البداية', end_date: 'تاريخ النهاية', days_count: 'عدد الأيام', reason: 'السبب',
                    visitor_name: 'اسم الزائر', visitor_relation: 'صلة القرابة / الصفة', student_name: 'اسم الطالب', purpose: 'سبب الزيارة',
                    pledge_text: 'نص التعهد', student_signed: 'توقيع الطالب', parent_signed: 'توقيع ولي الأمر',
                    symptoms: 'الأعراض / الحالة الصحية', period_name: 'الحصة', absent_teacher: 'المعلم الغائب', substitute_teacher: 'المعلم البديل',
                    meeting_time: 'الوقت', meeting_title: 'عنوان اللقاء / الاجتماع', meeting_type: 'نوع الاجتماع', participants_count: 'عدد الحاضرين', outcomes: 'المخرجات', recommendations: 'التوصيات',
                    achievement_type: 'نوع الإنجاز', points: 'النقاط',
                    sat_status: 'السبت (ت/م)', sun_status: 'الأحد (ت/م)', mon_status: 'الإثنين (ت/م)', tue_status: 'الثلاثاء (ت/م)', wed_status: 'الأربعاء (ت/م)',
                    weekly_eval: 'التقييم الأسبوعي', interactive_lessons_count: 'عدد الدروس التفاعلية'
                };

                const mockBySource = {
                    employee_violations: [
                        { employee_name: 'أحمد محمد', violation_type: 'تأخر صباحي', violation_date: '2023-10-15', repetition_level: 'أولى', action_taken: 'إنذار', status: 'مفتوحة', details: 'تأخر 30 دقيقة' },
                        { employee_name: 'سالم عبدالله', violation_type: 'غياب بدون عذر', violation_date: '2023-10-16', repetition_level: 'ثانية', action_taken: 'خصم يوم', status: 'مغلقة', details: 'لم يحضر' }
                    ],
                    teacher_absences: [
                        { day: 'الأحد', date: '2023-10-15', teacher_name: 'خالد الحربي', employee_name: 'خالد الحربي', attendance_type: 'تأخر', late_minutes: '20 دقيقة', check_in: '07:20', check_out: '13:30', notes: 'ظرف طارئ' }
                    ],
                    study_plans: [
                        { date: '2023-10-15', teacher_name: 'سعيد الزهراني', subject_name: 'الرياضيات', grade_name: 'الأول الثانوي', plan_title: 'الوحدة الثانية - المعادلات', plan_status: 'معتمد', notes: 'مكتمل' }
                    ],
                    followup_books: [
                        { day: 'الإثنين', date: '2023-10-16', teacher_name: 'عمر العتيبي', subject_name: 'الفيزياء', division_name: '1/أ', lesson_title: 'قوانين نيوتن', homework: 'حل تمارين ص 45', notes: 'تمت المتابعة' }
                    ],
                    employee_leaves: [
                        { employee_name: 'فهد القحطاني', leave_type: 'إجازة اضطرارية', start_date: '2023-10-18', end_date: '2023-10-19', days_count: '2', status: 'مقبولة', reason: 'ظروف عائلية' }
                    ],
                    parent_visits: [
                        { day: 'الثلاثاء', date: '2023-10-17', visitor_name: 'عبدالرحمن السالم', visitor_relation: 'ولي أمر', student_name: 'ريان عبدالرحمن', purpose: 'متابعة المستوى الدراسي', action_taken: 'الاجتماع مع المرشد والمعلم', notes: 'تم الاتفاق على خطة متابعة' }
                    ],
                    student_absences: [
                        { day: 'الأحد', date: '2023-10-15', student_name: 'سلطان فهد', grade_name: 'الثاني الثانوي', division_name: '2/أ', attendance_type: 'غائب' }
                    ],
                    student_violations: [
                        { date: '2023-10-15', student_name: 'نواف خالد', grade_name: 'الأول الثانوي', division_name: '1/ب', violation_type: 'عدم إحضار الكتاب المدرسي', action_taken: 'تنبيه شفهي', status: 'تمت المعالجة', details: '-' }
                    ],
                    parent_summons: [
                        { date: '2023-10-16', student_name: 'ياسر عبدالله', grade_name: 'الثالث المتوسط', division_name: '3/أ', reason: 'تكرر الغياب', status: 'حضر ولي الأمر', notes: 'تم توقيع خطة علاجية' }
                    ],
                    student_pledges: [
                        { date: '2023-10-16', student_name: 'راكان محمد', grade_name: 'الأول الثانوي', division_name: '1/أ', pledge_text: 'الالتزام بالحضور المبكر والزي المدرسي', student_signed: 'تم التوقيع', parent_signed: 'تم التوقيع' }
                    ],
                    clinic_visits: [
                        { date: '2023-10-17 09:30', student_name: 'طلال سعد', grade_name: 'السادس الابتدائي', division_name: '6/أ', symptoms: 'صداع وإجهاد', action_taken: 'إعطاء مسكن وراحة', status: 'عاد للفصل' }
                    ],
                    class_coverages: [
                        { day: 'الأحد', date: '2023-10-15', period_name: 'الحصة الثالثة', division_name: 'الأول الثانوي - 1/أ', subject_name: 'اللغة العربية', absent_teacher: 'محمد الشهري', substitute_teacher: 'علي الغامدي', notes: 'تمت التغطية' }
                    ],
                    meetings: [
                        { date: '2023-10-18', meeting_time: '10:00', meeting_title: 'لقاء معلمي القسم الثانوي', meeting_type: 'تربوي', participants_count: '14', outcomes: 'مناقشة نتائج الاختبارات القصيرة', recommendations: 'تفعيل حصص التقوية', status: 'مكتمل' }
                    ],
                    employee_achievements: [
                        { date: '2023-10-19', employee_name: 'سعيد الزهراني', achievement_type: 'مبادرة تعليمية', points: '50', details: 'تنفيذ درس تطبيقي نموذجي باستخدام التعلم النشط' }
                    ],
                    teacher_app_activation: [
                        { teacher_name: 'سعيد الزهراني', subject_name: 'الرياضيات', sat_status: 'ت:✓ | م:✓', sun_status: 'ت:✓ | م:✓', mon_status: 'ت:✓ | م:✓', tue_status: 'ت:✓ | م:✓', wed_status: 'ت:✓ | م:✓', weekly_eval: 'ممتاز (100%)', interactive_lessons_count: '12', notes: 'تحضير: 5 | متابعة: 5 | مكتبة: 2' },
                        { teacher_name: 'خالد الحربي', subject_name: 'الفيزياء', sat_status: 'ت:✓ | م:✓', sun_status: 'ت:✗ | م:✓', mon_status: 'ت:✓ | م:✓', tue_status: '✗', wed_status: 'ت:✓ | م:✓', weekly_eval: 'جيد جداً (80%)', interactive_lessons_count: '7', notes: 'تحضير: 3 | متابعة: 4 | مكتبة: 0' }
                    ],
                };

                let sourceRows = [];
                if (Array.isArray(value) && value.length > 0) {
                    sourceRows = value;
                } else {
                    sourceRows = mockBySource[source] || [
                        { day: 'الأحد', date: '2023-10-15', teacher_name: 'أحمد محمد', visit_type: 'توجيهية', evaluation: '95', notes: 'ممتاز', discussed_points: 'تنويع الاستراتيجيات' }
                    ];
                }

                const displayColumns = columns.length > 0 ? columns : Object.keys(sourceRows[0] || {}).filter(k => labelsDict[k]);

                return (
                    <div className="overflow-hidden rounded-2xl border border-slate-200/60 dark:border-slate-700/50 bg-white/50 dark:bg-slate-900/50 shadow-inner overflow-x-auto mt-2">
                        <table className="w-full text-right text-sm">
                            <thead className="bg-slate-100/50 dark:bg-slate-800/50 border-b border-slate-200/60 dark:border-slate-700/50">
                                <tr>
                                    {displayColumns.map(col => (
                                        <th key={col} className="px-5 py-3.5 font-black text-slate-700 dark:text-slate-300">{labelsDict[col] || col}</th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 dark:divide-slate-800/60">
                                {sourceRows.map((row, idx) => (
                                    <tr key={idx} className="hover:bg-white/80 dark:hover:bg-slate-800/30 transition-colors">
                                        {displayColumns.map(col => (
                                            <td key={col} className="px-5 py-4 text-slate-700 dark:text-slate-300">
                                                {col === 'visit_type' || col === 'status' ? (
                                                    <span className="bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 px-2 py-1.5 rounded-lg text-xs font-bold border border-slate-200 dark:border-slate-700">{row[col]}</span>
                                                ) : col === 'evaluation' ? (
                                                    <span className="font-bold text-emerald-600 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-500/10 px-2 py-1 rounded-md">{row[col]}</span>
                                                ) : col === 'teacher_name' || col === 'employee_name' ? (
                                                    <span className="font-bold text-slate-800 dark:text-white">{row[col]}</span>
                                                ) : (
                                                    <span className="font-medium text-slate-600 dark:text-slate-400">{row[col]}</span>
                                                )}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                );
            }

            default:
                return <span className="font-semibold text-slate-800 dark:text-slate-200 text-base">{value}</span>;
        }
    };

    return (
        <div className="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-sm animate-fade-in">
            <div className="relative bg-slate-50 dark:bg-slate-900 w-full max-w-5xl rounded-[32px] shadow-2xl overflow-hidden flex flex-col max-h-[90vh] animate-scale-in">
                <div className="p-6 md:p-8 border-b border-slate-200 dark:border-slate-800 flex justify-between items-center bg-white dark:bg-slate-900 z-10 sticky top-0 shadow-sm">
                    <div className="flex items-center gap-4">
                        <div className="w-12 h-12 rounded-2xl bg-primary-50 dark:bg-primary-500/10 text-primary-600 dark:text-primary-400 flex items-center justify-center border border-primary-100 dark:border-primary-500/20 shadow-inner">
                            <FileText size={24} />
                        </div>
                        <div>
                            <h2 className="text-xl font-black text-slate-800 dark:text-white">معاينة التقرير: {template?.name}</h2>
                            <p className="text-sm text-slate-500 dark:text-slate-400 mt-1 font-bold">هكذا سيبدو التقرير النهائي للإدارة بعد تقديمه</p>
                        </div>
                    </div>
                    <button onClick={onClose} className="p-2.5 bg-slate-100 dark:bg-slate-800 hover:bg-rose-100 hover:text-rose-600 dark:hover:bg-rose-500/20 dark:hover:text-rose-400 rounded-xl transition-colors">
                        <X size={20} />
                    </button>
                </div>
                
                <div className="p-6 md:p-8 overflow-y-auto">
                    {isDisciplinaryCouncilTemplate(template) ? (
                        <DisciplinaryCouncilReportSheet template={template} data={data} />
                    ) : (
                        <div className="max-w-4xl mx-auto space-y-8">
                            
                            <div className="bg-white dark:bg-slate-800/50 p-6 rounded-[1.5rem] border border-slate-200 dark:border-slate-700/50 shadow-sm flex items-center justify-between">
                                <div>
                                    <h3 className="text-lg font-black text-slate-800 dark:text-white mb-1">تفاصيل مقدم التقرير</h3>
                                    <p className="text-sm text-slate-500 font-semibold">بيانات تجريبية لمعاينة شكل التقرير</p>
                                </div>
                                <div className="text-right">
                                    <p className="text-sm font-bold text-slate-800 dark:text-slate-200">الاسم: الموظف التجريبي</p>
                                    <p className="text-xs text-slate-500 mt-1">تاريخ التقديم: 2026-07-20</p>
                                </div>
                            </div>

                            <div className="space-y-6">
                                {(template?.fields || []).map((field, idx) => (
                                    <div key={idx} className="bg-white dark:bg-slate-800/50 p-6 rounded-[1.5rem] border border-slate-200 dark:border-slate-700/50 shadow-sm">
                                        <h3 className="text-base font-black text-slate-800 dark:text-slate-200 mb-4 pb-3 border-b border-slate-100 dark:border-slate-700/50 flex items-center gap-2">
                                            <div className="w-1.5 h-4 bg-primary-500 rounded-full" />
                                            {field.name}
                                        </h3>
                                        <div className="px-2">
                                            {renderFieldValue(field, data[field.name])}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </div>
                    )}
                </div>
                
                <div className="p-6 border-t border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 flex justify-end">
                    <button onClick={onClose} className="px-6 py-2.5 bg-primary-600 hover:bg-primary-700 text-white font-bold rounded-xl transition-colors shadow-sm shadow-primary-500/30">
                        إغلاق المعاينة
                    </button>
                </div>
            </div>
        </div>
    );
}
