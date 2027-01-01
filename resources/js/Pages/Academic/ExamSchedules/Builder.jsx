import React, { useState, useEffect } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Save, Plus, X, Calendar as CalendarIcon, ChevronRight, Trash2, Edit3, BookOpen, Clock, AlertCircle, MapPin, Users, Download, Wand, FileText, Printer, ToggleLeft, ToggleRight, Search, Layers, GraduationCap, School, Send, Archive, CheckCircle2, FileEdit, RotateCcw, Upload, FileSpreadsheet, Calculator, FlaskConical, Globe, Laptop, Music, Palette, Microscope, Languages, Feather } from 'lucide-react';
import ToastNotification from '@/Components/ToastNotification';
import { Transition, Dialog } from '@headlessui/react';
import dayjs from 'dayjs';
import 'dayjs/locale/ar';
import Swal from 'sweetalert2';
import TimelineView from './TimelineView';
import ImportModal from './ImportModal';
import SelectInput from '@/Components/SelectInput';
import FlatpickrInput from '@/Components/FlatpickrInput';
import { downloadExamScheduleTemplate } from '@/Utils/examScheduleExcel';

const SUBJECT_ICON_MAP = {
    BookOpen,
    Calculator,
    FlaskConical,
    Globe,
    Laptop,
    Music,
    Palette,
    Microscope,
    Languages,
    Feather,
};

const renderSubjectIcon = (iconName, size = 15, className = '') => {
    const IconComp = SUBJECT_ICON_MAP[iconName] || BookOpen;
    return <IconComp size={size} className={className} />;
};

// Dynamic color generator based on subject ID for a premium, brand-aligned look
const getSubjectColor = (id) => {
    const colors = [
        'bg-primary-500 text-white', 
        'bg-accent-500 text-white', 
        'bg-dark-700 text-white',
        'bg-emerald-600 text-white',
        'bg-amber-500 text-white',
        'bg-slate-600 text-white'
    ];
    return colors[id % colors.length];
};

const getSubjectLightColor = (id) => {
    const colors = [
        // Primary
        'bg-primary-50/80 border-primary-200 text-primary-700 dark:bg-primary-900/30 dark:border-primary-700/50 dark:text-primary-300',
        // Accent
        'bg-accent-50/80 border-accent-200 text-accent-700 dark:bg-accent-900/30 dark:border-accent-700/50 dark:text-accent-300',
        // Dark
        'bg-dark-100/80 border-dark-300 text-dark-700 dark:bg-dark-900/50 dark:border-dark-700/50 dark:text-dark-300',
        // Emerald
        'bg-emerald-50/80 border-emerald-200 text-emerald-700 dark:bg-emerald-900/30 dark:border-emerald-700/50 dark:text-emerald-300',
        // Amber
        'bg-amber-50/80 border-amber-200 text-amber-700 dark:bg-amber-900/30 dark:border-amber-700/50 dark:text-amber-300',
        // Slate
        'bg-slate-100/80 border-slate-200 text-slate-700 dark:bg-slate-800/50 dark:border-slate-700/50 dark:text-slate-300'
    ];
    return colors[id % colors.length];
};

export default function Builder({ examSchedule, grades, subjects, holidays = [], teachers = [], halls = [], previousSchedules = [] }) {
    const { auth } = usePage().props;
    const schoolName = auth?.user?.branch?.name || 'المدارس الذكية';

    const [toast, setToast] = useState(null);
    const [dates, setDates] = useState([]);
    const [localItems, setLocalItems] = useState([]);
    const [viewMode, setViewMode] = useState('grid');
    const [searchQuery, setSearchQuery] = useState('');
    const [isImportModalOpen, setIsImportModalOpen] = useState(false);
    
    // Stage Tabs Logic
    const [activeStage, setActiveStage] = useState('كل المراحل');
    const uniqueStages = [...new Set(grades.map(g => g.section?.name).filter(Boolean))];
    const filteredGrades = activeStage === 'كل المراحل' 
        ? grades 
        : grades.filter(g => g.section?.name === activeStage);

    // Slide-over state
    const [isSlideOverOpen, setIsSlideOverOpen] = useState(false);
    const [activeCell, setActiveCell] = useState(null); 
    const [editingItemGroup, setEditingItemGroup] = useState(null); 
    const [isSaving, setIsSaving] = useState(false);
    
    // Export Modal State
    const [isExportModalOpen, setIsExportModalOpen] = useState(false);
    const [exportSettings, setExportSettings] = useState({
        showProctors: true,
        showRooms: true,
        showSyllabus: false,
        showTimes: true
    });
    
    const handleExport = () => {
        const stageQuery = activeStage === 'كل المراحل' ? '' : `&stage=${encodeURIComponent(activeStage)}`;
        const query = `?proctors=${exportSettings.showProctors?1:0}&rooms=${exportSettings.showRooms?1:0}&syllabus=${exportSettings.showSyllabus?1:0}&times=${exportSettings.showTimes?1:0}${stageQuery}`;
        window.open(route('academic.exam-schedules.print', examSchedule.id) + query, '_blank');
        setIsExportModalOpen(false);
    };
    
    const [formData, setFormData] = useState({
        subject_id: '',
        start_time: '',
        end_time: '',
        room: '',
        hall_ids: [],
        proctor_ids: [],
        syllabus: '',
        division_ids: []
    });

    const [newDateValue, setNewDateValue] = useState('');
    const [autoSave, setAutoSave] = useState(false);
    const [subjectSearch, setSubjectSearch] = useState('');
    const [hallSearch, setHallSearch] = useState('');
    const [drawerError, setDrawerError] = useState('');

    useEffect(() => {
        if (typeof window !== 'undefined') {
            const params = new URLSearchParams(window.location.search);
            if (params.get('import') === '1') {
                setIsImportModalOpen(true);
            }
        }
    }, []);

    useEffect(() => {
        if (Array.isArray(examSchedule.items)) {
            const initialItems = examSchedule.items.map(item => ({
                id: item.id || Math.random().toString(36).substr(2, 9),
                division_id: item.division_id,
                subject_id: item.subject_id,
                exam_date: dayjs(item.exam_date).format('YYYY-MM-DD'),
                start_time: item.start_time ? item.start_time.substring(0, 5) : '',
                end_time: item.end_time ? item.end_time.substring(0, 5) : '',
                room: item.room || '',
                hall_ids: Array.isArray(item.halls) ? item.halls.map(h => h.id) : [],
                syllabus: item.syllabus || '',
                proctor_ids: item.proctors ? item.proctors.map(p => p.id) : [],
                proctors: item.proctors || [],
                subject_name: item.subject?.name,
                subject_icon: item.subject?.icon || 'BookOpen',
                division_name: item.division?.name,
                grade_id: item.division?.grade_id
            }));
            
            setLocalItems(initialItems);
            const uniqueDates = [...new Set(initialItems.map(i => dayjs(i.exam_date).format('YYYY-MM-DD')))].sort();
            setDates(uniqueDates);
        }
    }, [examSchedule]);

    const handleApplyImportedItems = (importedItems, mode) => {
        let nextItems;
        if (mode === 'replace') {
            nextItems = importedItems;
        } else {
            const map = new Map();
            localItems.forEach((item) => {
                const key = `${item.division_id}_${item.subject_id}_${item.exam_date}`;
                map.set(key, item);
            });
            importedItems.forEach((item) => {
                const key = `${item.division_id}_${item.subject_id}_${item.exam_date}`;
                map.set(key, item);
            });
            nextItems = Array.from(map.values());
        }

        setLocalItems(nextItems);
        const uniqueDates = [...new Set(nextItems.map((i) => i.exam_date))].sort();
        setDates(uniqueDates);
        setToast({
            message: `تم إدراج ${importedItems.length} اختبار في شاشة التصميم. راجعها ثم اضغط حفظ أو اعتماد ونشر.`,
            type: 'success',
        });
    };

    const handleExportExcel = async () => {
        await downloadExamScheduleTemplate({
            examSchedule,
            grades,
            subjects,
            teachers,
            holidays,
            existingItems: localItems,
            schoolName,
        });
        setIsExportModalOpen(false);
        setToast({ message: 'تم تصدير جدول الاختبارات إلى ملف Excel بنجاح.', type: 'success' });
    };

    const handleDateInput = (val) => {
        const selectedDate = typeof val === 'string' ? val : val?.target?.value;
        if (selectedDate) {
            // Check holidays
            const isHoliday = holidays.find(h => {
                const start = dayjs(h.start_date).startOf('day');
                const end = dayjs(h.end_date).endOf('day');
                const current = dayjs(selectedDate).startOf('day');
                return current.isSame(start, 'day') || current.isSame(end, 'day') || (current.isAfter(start) && current.isBefore(end));
            });

            if (isHoliday) {
                Swal.fire({
                    icon: 'warning',
                    title: 'تنبيه: إجازة رسمية',
                    text: `هذا التاريخ يوافق إجازة رسمية (${isHoliday.name}). هل أنت متأكد من رغبتك في إضافة يوم لاختبارات فيه؟`,
                    showCancelButton: true,
                    confirmButtonText: 'نعم، أضف اليوم',
                    cancelButtonText: 'تراجع',
                    confirmButtonColor: '#eab308'
                }).then((result) => {
                    if (result.isConfirmed) {
                        addSelectedDate(selectedDate);
                    }
                });
            } else {
                addSelectedDate(selectedDate);
            }
        }
        setNewDateValue(''); // Reset for next time
    };

    const handleAutoSchedule = () => {
        if (dates.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'لا يوجد أيام',
                text: 'يرجى إضافة الأيام/التواريخ المخصصة للاختبارات أولاً قبل التوزيع التلقائي.',
                confirmButtonText: 'حسناً',
                confirmButtonColor: '#4f46e5'
            });
            return;
        }

        Swal.fire({
            icon: 'question',
            title: 'التوزيع التلقائي العادل ✨',
            text: 'هل أنت متأكد أنك تريد توزيع المواد تلقائياً؟ سيتم مسح أي جدول حالي غير محفوظ في هذه الشاشة.',
            showCancelButton: true,
            confirmButtonText: 'نعم، قم بالتوزيع',
            cancelButtonText: 'إلغاء',
            confirmButtonColor: '#8b5cf6'
        }).then((result) => {
            if (result.isConfirmed) {
                runAutoScheduleMagic();
            }
        });
    };

    const runAutoScheduleMagic = () => {
        const newLocalItems = [];
        const highWeightKeywords = ['رياضيات', 'علوم', 'فيزياء', 'كيمياء', 'أحياء', 'إنجليزي', 'لغة إنجليزية', 'لغتي'];

        grades.forEach(grade => {
            if (!grade.subjects || grade.subjects.length === 0) return;
            
            // Separate subjects
            const highWeightSubjects = [];
            const normalSubjects = [];
            
            grade.subjects.forEach(subject => {
                const isHigh = highWeightKeywords.some(kw => subject.name.includes(kw));
                if (isHigh) highWeightSubjects.push(subject);
                else normalSubjects.push(subject);
            });
            
            // Shuffle arrays for randomness (so it's not always the exact same order)
            const shuffle = (array) => array.sort(() => Math.random() - 0.5);
            shuffle(highWeightSubjects);
            shuffle(normalSubjects);
            
            // Map subjects to dates
            const dateAssignments = dates.map(() => []);
            
            // Assign high weight subjects trying to skip days (gap)
            let currentDateIndex = 0;
            highWeightSubjects.forEach(subject => {
                dateAssignments[currentDateIndex].push(subject);
                currentDateIndex += 2; // skip a day
                if (currentDateIndex >= dates.length) {
                    currentDateIndex = 1; // start filling gaps
                    if (currentDateIndex >= dates.length) currentDateIndex = 0; // fallback
                }
            });
            
            // Fill remaining with normal subjects
            // Find days with fewest subjects
            normalSubjects.forEach(subject => {
                // Find index with minimum subjects
                let minIdx = 0;
                let minCount = dateAssignments[0].length;
                for (let i = 1; i < dates.length; i++) {
                    if (dateAssignments[i].length < minCount) {
                        minCount = dateAssignments[i].length;
                        minIdx = i;
                    }
                }
                dateAssignments[minIdx].push(subject);
            });
            
            // Create items for each division
            grade.divisions.forEach(division => {
                dates.forEach((date, dateIdx) => {
                    const subjectsOnThisDay = dateAssignments[dateIdx];
                    subjectsOnThisDay.forEach((subject, subjIdx) => {
                        
                        // Assign dummy times based on how many subjects are on this day
                        let start_time = '08:00';
                        let end_time = '09:30';
                        if (subjIdx === 1) {
                            start_time = '10:00';
                            end_time = '11:30';
                        } else if (subjIdx > 1) {
                            start_time = `1${subjIdx}:00`;
                            end_time = `1${subjIdx}:30`;
                        }
                        
                        newLocalItems.push({
                            id: Math.random().toString(36).substr(2, 9),
                            division_id: division.id,
                            subject_id: subject.id,
                            exam_date: date,
                            start_time: start_time,
                            end_time: end_time,
                            room: '',
                            syllabus: '',
                            proctor_ids: [],
                            proctors: [],
                            subject_name: subject.name,
                            division_name: division.name,
                            grade_id: grade.id
                        });
                    });
                });
            });
        });
        
        setLocalItems(newLocalItems);
        setToast({ message: 'تم التوزيع التلقائي العادل للمواد بنجاح! راجع الجدول ثم اضغط اعتماد ونشر.', type: 'success' });
    };

    const addSelectedDate = (selectedDate) => {
        if (!dates.includes(selectedDate)) {
            setDates([...dates, selectedDate].sort());
        } else {
            setToast({ message: 'التاريخ موجود مسبقاً', type: 'error' });
        }
    };

    const removeDate = (dateToRemove) => {
        if(confirm('هل أنت متأكد من إزالة هذا اليوم؟ سيتم حذف جميع الاختبارات المجدولة فيه.')) {
            setDates(dates.filter(d => d !== dateToRemove));
            setLocalItems(localItems.filter(item => item.exam_date !== dateToRemove));
        }
    };

    const openDrawer = (date, grade, existingGroup = null) => {
        setActiveCell({ date, grade });
        if (existingGroup) {
            setEditingItemGroup(existingGroup);
            setFormData({
                subject_id: existingGroup.subject_id,
                start_time: existingGroup.start_time || '',
                end_time: existingGroup.end_time || '',
                room: existingGroup.room || '',
                hall_ids: existingGroup.hall_ids || [],
                proctor_ids: existingGroup.proctor_ids || [],
                syllabus: existingGroup.syllabus,
                division_ids: existingGroup.items.map(i => i.division_id)
            });
        } else {
            const groups = getGroupedItemsForCell(date, grade.id);
            const scheduledDivisions = new Set();
            groups.forEach(g => g.items.forEach(i => scheduledDivisions.add(i.division_id)));
            const unscheduledDivisions = grade.divisions.filter(d => !scheduledDivisions.has(d.id)).map(d => d.id);
            const defaultDivisions = unscheduledDivisions.length > 0
                ? unscheduledDivisions
                : grade.divisions.map(d => d.id);

            setEditingItemGroup(null);
            setFormData({
                subject_id: '',
                start_time: '',
                end_time: '',
                room: '',
                hall_ids: [],
                proctor_ids: [],
                syllabus: '',
                division_ids: defaultDivisions
            });
        }
        setDrawerError('');
        setIsSlideOverOpen(true);
    };

    // Compute active student counts & real-time hall seat availability for the active drawer slot
    const divisionCountMap = React.useMemo(() => {
        const map = {};
        grades.forEach(g => {
            (g.divisions || []).forEach(d => {
                map[d.id] = Number(d.students_count || 0);
            });
        });
        return map;
    }, [grades]);

    const selectedStudentsCount = React.useMemo(() => {
        return (formData.division_ids || []).reduce((sum, dId) => sum + (divisionCountMap[dId] || 0), 0);
    }, [formData.division_ids, divisionCountMap]);

    // Calculate seats already booked in each hall by OTHER overlapping exam items on the same date/time
    const hallSlotOccupancy = React.useMemo(() => {
        const booked = {};
        const lockedSingleGrade = {};
        if (!activeCell?.date) return { booked, lockedSingleGrade };

        const editingIds = new Set((editingItemGroup?.items || []).map(i => i.id));
        const otherItems = localItems.filter(i => i.exam_date === activeCell.date && !editingIds.has(i.id));

        // Group overlapping other items by (subject_id, start, end, hall_ids)
        const groups = {};
        otherItems.forEach(item => {
            const overlaps = (!formData.start_time || !formData.end_time || !item.start_time || !item.end_time)
                ? true
                : (formData.start_time < item.end_time && item.start_time < formData.end_time);
            if (!overlaps) return;

            const hIds = Array.isArray(item.hall_ids) ? [...item.hall_ids].sort() : [];
            if (hIds.length === 0) return;

            const gKey = `${item.subject_id}_${item.start_time}_${item.end_time}_${hIds.join(',')}`;
            if (!groups[gKey]) {
                groups[gKey] = { hall_ids: hIds, division_ids: new Set(), grade_id: item.grade_id };
            }
            groups[gKey].division_ids.add(item.division_id);
        });

        Object.values(groups).forEach(grp => {
            let groupStudents = 0;
            grp.division_ids.forEach(dId => { groupStudents += (divisionCountMap[dId] || 0); });
            const share = grp.hall_ids.length > 0 ? Math.ceil(groupStudents / grp.hall_ids.length) : groupStudents;
            grp.hall_ids.forEach(hId => {
                booked[hId] = (booked[hId] || 0) + share;
                if (grp.grade_id !== activeCell.grade?.id) {
                    lockedSingleGrade[hId] = true;
                }
            });
        });

        return { booked, lockedSingleGrade };
    }, [activeCell, editingItemGroup, localItems, formData.start_time, formData.end_time, divisionCountMap]);

    const selectedHallsCapacity = React.useMemo(() => {
        return (formData.hall_ids || []).reduce((sum, hId) => {
            const hall = halls.find(h => h.id === hId);
            if (!hall) return sum;
            const usable = Number(hall.effective_capacity || hall.capacity || 0);
            const already = hallSlotOccupancy.booked[hId] || 0;
            return sum + Math.max(0, usable - already);
        }, 0);
    }, [formData.hall_ids, halls, hallSlotOccupancy]);

    const toggleHallSelection = (hallId) => {
        setFormData(prev => {
            const current = prev.hall_ids || [];
            const nextIds = current.includes(hallId)
                ? current.filter(id => id !== hallId)
                : [...current, hallId];
            const summary = halls.filter(h => nextIds.includes(h.id)).map(h => h.name).join('، ');
            return { ...prev, hall_ids: nextIds, room: summary };
        });
    };

    const saveCellData = (e) => {
        e.preventDefault();
        setDrawerError('');
        if (!formData.subject_id || formData.division_ids.length === 0) {
            const msg = 'يرجى تحديد المادة الدراسية وشعبة واحدة على الأقل.';
            setDrawerError(msg);
            setToast({ message: msg, type: 'error' });
            return;
        }
        if (formData.start_time && formData.end_time && formData.start_time >= formData.end_time) {
            const msg = 'وقت الانتهاء يجب أن يكون بعد وقت البدء.';
            setDrawerError(msg);
            setToast({ message: msg, type: 'error' });
            return;
        }

        // Prevent same division from having two overlapping exams on the same day
        if (activeCell?.date && formData.start_time && formData.end_time) {
            const editingIds = new Set((editingItemGroup?.items || []).map(i => i.id));
            const overlapping = localItems.find(item =>
                item.exam_date === activeCell.date &&
                !editingIds.has(item.id) &&
                formData.division_ids.includes(item.division_id) &&
                item.start_time &&
                item.end_time &&
                formData.start_time < item.end_time &&
                item.start_time < formData.end_time
            );
            if (overlapping) {
                const msg = `تعارض توقيت للشعبة (${overlapping.division_name || ''}): لديها اختبار (${overlapping.subject_name || ''}) من ${overlapping.start_time} إلى ${overlapping.end_time}. اختر وقتاً منفصلاً.`;
                setDrawerError(msg);
                setToast({ message: msg, type: 'error' });
                return;
            }
        }

        if ((formData.hall_ids || []).length > 0 && selectedStudentsCount > 0 && selectedHallsCapacity < selectedStudentsCount) {
            const msg = `السعة المتاحة في القاعات المختارة (${selectedHallsCapacity} مقعد) لا تكفي لطلاب الشعب المحددة (${selectedStudentsCount} طالب). يرجى إضافة قاعة أخرى.`;
            setDrawerError(msg);
            setToast({ message: msg, type: 'error' });
            return;
        }

        processSaveCell();
    };

    const processSaveCell = () => {
        const subject = subjects.find(s => s.id == formData.subject_id);
        
        let newItems = [...localItems];
        if (editingItemGroup) {
            const idsToRemove = editingItemGroup.items.map(i => i.id);
            newItems = newItems.filter(i => !idsToRemove.includes(i.id));
        }

        const selectedHallNames = formData.hall_ids?.length > 0
            ? halls.filter(h => formData.hall_ids.includes(h.id)).map(h => h.name).join('، ')
            : formData.room;

        const itemsToAdd = formData.division_ids.map(divId => {
            const division = activeCell.grade.divisions.find(d => d.id == divId);
            return {
                id: Math.random().toString(36).substr(2, 9),
                division_id: divId,
                subject_id: formData.subject_id,
                exam_date: activeCell.date,
                start_time: formData.start_time,
                end_time: formData.end_time,
                room: selectedHallNames,
                hall_ids: formData.hall_ids || [],
                proctor_ids: formData.proctor_ids,
                proctors: teachers.filter(t => formData.proctor_ids.includes(t.id)),
                syllabus: formData.syllabus,
                subject_name: subject?.name,
                subject_icon: subject?.icon || 'BookOpen',
                division_name: division?.name,
                grade_id: activeCell.grade.id
            };
        });

        const newlyUpdatedItems = [...newItems, ...itemsToAdd];
        setLocalItems(newlyUpdatedItems);
        setDrawerError('');
        setIsSlideOverOpen(false);

        if (autoSave) {
            saveScheduleToDatabase(newlyUpdatedItems);
        } else {
            setToast({
                message: editingItemGroup
                    ? `تم تحديث اختبار (${subject?.name || ''}) في الجدول. لا تنسَ الضغط على «حفظ» لاعتماد التعديلات.`
                    : `تمت إضافة اختبار (${subject?.name || ''}) بنجاح. لا تنسَ الضغط على «حفظ» لاعتماد الجدول.`,
                type: 'success',
            });
        }
    };

    const deleteGroup = (group) => {
        if(confirm('حذف هذا الاختبار؟')) {
            const idsToRemove = group.items.map(i => i.id);
            const newlyUpdatedItems = localItems.filter(i => !idsToRemove.includes(i.id));
            setLocalItems(newlyUpdatedItems);
            
            if (autoSave) {
                saveScheduleToDatabase(newlyUpdatedItems);
            }
        }
    };

    const saveScheduleToDatabase = (itemsToSave = null, publish = false) => {
        const items = Array.isArray(itemsToSave) ? itemsToSave : localItems;
        setIsSaving(true);
        router.post(route('academic.exam-schedules.items.update', examSchedule.id), {
            publish: Boolean(publish),
            items: items.map(i => ({
                division_id: i.division_id,
                subject_id: i.subject_id,
                exam_date: i.exam_date,
                start_time: i.start_time,
                end_time: i.end_time,
                room: i.room,
                hall_ids: i.hall_ids || [],
                proctor_ids: i.proctor_ids,
                syllabus: i.syllabus
            }))
        }, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: (page) => {
                setToast({
                    message: page?.props?.flash?.success || (publish ? 'تم اعتماد ونشر الجدول وإرسال الإشعارات بنجاح!' : 'تم حفظ الجدول بنجاح!'),
                    type: 'success'
                });
            },
            onError: (errors) => {
                const errorMessages = Object.values(errors || {})
                    .flat()
                    .filter(Boolean);
                const message = errorMessages.length > 0
                    ? errorMessages.join('\n')
                    : 'حدث خطأ أثناء حفظ الجدول. يرجى التحقق من البيانات والتعارضات.';
                setToast({ message: errorMessages[0] || 'تعذر حفظ الجدول', type: 'error' });
                Swal.fire({
                    icon: 'error',
                    title: 'تعذر حفظ الجدول',
                    text: message,
                    confirmButtonText: 'حسناً',
                    confirmButtonColor: '#ef4444',
                });
            },
            onFinish: () => setIsSaving(false)
        });
    };

    const handlePublishSchedule = () => {
        if (localItems.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'الجدول فارغ',
                text: 'لا يمكن اعتماد ونشر جدول فارغ. يرجى إضافة اختبار واحد على الأقل أولاً.',
                confirmButtonText: 'حسناً',
            });
            return;
        }

        Swal.fire({
            icon: 'question',
            title: 'اعتماد ونشر الجدول',
            text: 'سيتم حفظ التعديلات ونشر الجدول وإرسال إشعارات فورية للطلاب وأولياء الأمور والمعلمين المكلّفين بالمراقبة.',
            showCancelButton: true,
            confirmButtonText: 'نعم، اعتمد وانشر',
            cancelButtonText: 'إلغاء',
            confirmButtonColor: '#10b981',
        }).then((result) => {
            if (result.isConfirmed) {
                saveScheduleToDatabase(null, true);
            }
        });
    };

    const handleStatusChange = (targetStatus) => {
        router.patch(route('academic.exam-schedules.status', examSchedule.id), { status: targetStatus }, {
            preserveScroll: true,
            onSuccess: (page) => {
                setToast({
                    message: page?.props?.flash?.success || 'تم تحديث حالة الجدول بنجاح',
                    type: 'success',
                });
            },
        });
    };

    const getGroupedItemsForCell = (date, gradeId) => {
        const itemsInCell = localItems.filter(i => i.exam_date === date && i.grade_id == gradeId);
        const groups = {};
        itemsInCell.forEach(item => {
            const key = `${item.subject_id}_${item.start_time}_${item.end_time}_${item.room}_${item.proctor_ids?.join(',')}_${item.syllabus}`;
            if (!groups[key]) {
                groups[key] = {
                    subject_id: item.subject_id,
                    subject_name: item.subject_name,
                    subject_icon: item.subject_icon || subjects.find(s => s.id == item.subject_id)?.icon || 'BookOpen',
                    start_time: item.start_time,
                    end_time: item.end_time,
                    room: item.room,
                    hall_ids: item.hall_ids || [],
                    proctor_ids: item.proctor_ids,
                    proctors: item.proctors,
                    syllabus: item.syllabus,
                    items: []
                };
            }
            groups[key].items.push(item);
        });
        return Object.values(groups);
    };

    const toggleDivisionSelection = (divId) => {
        setFormData(prev => {
            const isSelected = prev.division_ids.includes(divId);
            return {
                ...prev,
                division_ids: isSelected 
                    ? prev.division_ids.filter(id => id !== divId)
                    : [...prev.division_ids, divId]
            };
        });
    };

    const toggleProctorSelection = (proctorId) => {
        setFormData(prev => {
            const isSelected = prev.proctor_ids.includes(proctorId);
            return {
                ...prev,
                proctor_ids: isSelected 
                    ? prev.proctor_ids.filter(id => id !== proctorId)
                    : [...prev.proctor_ids, proctorId]
            };
        });
    };

    // Live Dimming Filter Logic
    const checkMatch = (group) => {
        if (!searchQuery.trim()) return true;
        
        const q = searchQuery.toLowerCase().trim();
        const subjectMatch = group.subject_name.toLowerCase().includes(q);
        const roomMatch = group.room ? group.room.toLowerCase().includes(q) : false;
        const proctorsMatch = group.proctors && group.proctors.some(p => p.name.toLowerCase().includes(q));
        
        return subjectMatch || roomMatch || proctorsMatch;
    };
    // Smart Conflict Indicators Logic
    const getConflicts = (group, date) => {
        if (!group.start_time || !group.end_time) return [];
        
        const conflicts = [];
        const groupItemIds = group.items.map(i => i.id);
        const otherItemsOnDate = localItems.filter(i => i.exam_date === date && !groupItemIds.includes(i.id));
        
        const conflictedRooms = new Set();
        const conflictedProctors = new Set();
        const conflictedDivisions = new Set();
        const groupDivisionIds = new Set(group.items.map(i => i.division_id));

        otherItemsOnDate.forEach(item => {
            if (!item.start_time || !item.end_time) return;
            
            // Check time overlap
            if (group.start_time < item.end_time && item.start_time < group.end_time) {
                // Check same division overlapping itself
                if (groupDivisionIds.has(item.division_id)) {
                    conflictedDivisions.add(item.division_name || `شعبة #${item.division_id}`);
                }

                // Only flag room conflict if a shared hall explicitly disallows mixed grades
                const sharedHallIds = (group.hall_ids || []).filter(hid => (item.hall_ids || []).includes(hid));
                sharedHallIds.forEach(hid => {
                    const hallObj = halls.find(h => h.id === hid);
                    if (hallObj && hallObj.allow_mixed_grades === false) {
                        conflictedRooms.add(hallObj.name);
                    }
                });

                // Check proctors only when assigned to DIFFERENT specified rooms at the same time
                const sameRoom = group.room && item.room && group.room === item.room;
                if (!sameRoom && group.proctor_ids && item.proctor_ids) {
                    group.proctors?.forEach(p => {
                        if (item.proctor_ids.includes(p.id)) {
                            conflictedProctors.add(p.name);
                        }
                    });
                }
            }
        });

        if (conflictedDivisions.size > 0) {
            conflicts.push(`تعارض وقت لنفس الشعبة (${[...conflictedDivisions].join('، ')}).`);
        }
        if (conflictedRooms.size > 0) {
            conflicts.push(`القاعة (${[...conflictedRooms].join('، ')}) محجوزة.`);
        }
        if (conflictedProctors.size > 0) {
            conflicts.push(`المعلم (${[...conflictedProctors].map(n => n.split(' ')[0]).join('، ')}) مكلف بمراقبة صف آخر.`);
        }

        return conflicts;
    };
    const getStageIcon = (stageName) => {
        if (!stageName || typeof stageName !== 'string') return <Layers size={16} />;
        if (stageName.includes('ابتدائي')) return <School size={16} />;
        if (stageName.includes('متوسط')) return <BookOpen size={16} />;
        if (stageName.includes('ثانوي')) return <GraduationCap size={16} />;
        return <Layers size={16} />;
    };

    return (
        <AdminLayout activeMenu="جداول الاختبارات">
            <Head title={`بناء الجدول - ${examSchedule.title}`} />
            {toast && <ToastNotification message={toast.message} type={toast.type} onClose={() => setToast(null)} />}

            {/* Unified Header & Controls */}
            <div className="space-y-4 mb-6">
                <div className="erp-page-header">
                    <div className="relative z-10 flex flex-col xl:flex-row justify-between items-start xl:items-center gap-4">
                        <div className="flex items-center gap-4 w-full xl:w-auto min-w-0">
                            <div className="erp-page-header-icon">
                                <CalendarIcon size={24} strokeWidth={1.8} />
                            </div>
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-black text-slate-900 dark:text-white tracking-tight truncate">
                                        {examSchedule.title}
                                    </h1>
                                    {examSchedule.status === 'published' ? (
                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30">
                                            <CheckCircle2 size={12} />
                                            منشور ومعتمد
                                        </span>
                                    ) : examSchedule.status === 'archived' ? (
                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-600">
                                            <Archive size={12} />
                                            مؤرشف
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-bold bg-amber-50 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30">
                                            <FileEdit size={12} />
                                            مسودة (مخفي عن الطلاب والمعلمين)
                                        </span>
                                    )}
                                </div>
                                <p className="text-xs sm:text-sm text-slate-500 dark:text-slate-400 font-semibold mt-1">
                                    {examSchedule.period?.month_name || examSchedule.period?.name || ''}
                                    {examSchedule.period?.semester?.name ? ` - ${examSchedule.period.semester.name}` : ''}
                                    {(examSchedule.period?.semester?.academic_year?.name || examSchedule.period?.semester?.academicYear?.name)
                                        ? ` (${examSchedule.period?.semester?.academic_year?.name || examSchedule.period?.semester?.academicYear?.name})`
                                        : ''}
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 w-full xl:w-auto xl:justify-end">
                            <Link href={route('academic.exam-schedules.index')} className="erp-btn erp-btn-secondary !min-h-[36px] !py-1.5 !px-3 text-xs">
                                <ChevronRight size={15} />
                                <span>العودة</span>
                            </Link>

                            <Link
                                href={route('academic.exam-schedules.seating', examSchedule.id)}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/15 text-emerald-800 dark:text-emerald-300 hover:bg-emerald-700 hover:text-white text-xs font-bold transition-colors min-h-[36px]"
                            >
                                <Users size={15} />
                                <span>توزيع الطلاب وأرقام الجلوس</span>
                            </Link>

                            <button
                                type="button"
                                onClick={() => saveScheduleToDatabase(null, false)}
                                disabled={isSaving}
                                className="erp-btn bg-primary-600 hover:bg-primary-700 text-white !min-h-[36px] !py-1.5 !px-4 text-xs font-bold disabled:opacity-70"
                            >
                                <Save size={15} className={isSaving ? 'animate-pulse' : ''} />
                                <span>{isSaving ? 'جاري الحفظ...' : (examSchedule.status === 'published' ? 'حفظ التعديلات' : 'حفظ كمسودة')}</span>
                            </button>

                            {examSchedule.status !== 'published' ? (
                                <button
                                    type="button"
                                    onClick={handlePublishSchedule}
                                    disabled={isSaving}
                                    className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white !min-h-[36px] !py-1.5 !px-4 text-xs font-bold disabled:opacity-70"
                                >
                                    <Send size={15} />
                                    <span>اعتماد ونشر</span>
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => handleStatusChange('draft')}
                                    className="erp-btn bg-amber-50 hover:bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30 !min-h-[36px] !py-1.5 !px-3 text-xs font-bold"
                                    title="إرجاع الجدول لحالة مسودة"
                                >
                                    <RotateCcw size={14} />
                                    <span>إرجاع لمسودة</span>
                                </button>
                            )}
                        </div>
                    </div>
                </div>

                {/* Clean Secondary Toolbar: Day Creation & Schedule Tools */}
                <div className="erp-card p-3 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="flex items-center gap-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 px-3 py-1.5 rounded-md text-xs font-bold">
                            <Plus size={15} className="text-emerald-700 dark:text-emerald-400 shrink-0" />
                            <span className="shrink-0">إضافة يوم للجدول:</span>
                            <FlatpickrInput
                                type="date"
                                className="!border-none !bg-transparent !focus:ring-0 !text-xs !font-bold !w-28 !p-0 !cursor-pointer dark:!text-white !shadow-none min-h-[auto]"
                                value={newDateValue}
                                onChange={handleDateInput}
                                placeholder="اختر تاريخاً..."
                                options={{
                                    minDate: examSchedule.period?.fill_start_date,
                                    maxDate: examSchedule.period?.fill_end_date
                                }}
                            />
                        </div>

                        {examSchedule.period?.fill_start_date && examSchedule.period?.fill_end_date && (
                            <span className="text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                                الفترة المسموحة: <strong className="tabular-nums">{String(examSchedule.period.fill_start_date).slice(0, 10)}</strong> إلى <strong className="tabular-nums">{String(examSchedule.period.fill_end_date).slice(0, 10)}</strong>
                            </span>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => setAutoSave(!autoSave)}
                            className={`inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-md border text-xs font-semibold transition-colors ${
                                autoSave
                                    ? 'bg-emerald-50 dark:bg-emerald-500/15 border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300'
                                    : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'
                            }`}
                            title={autoSave ? 'الحفظ التلقائي مفعل' : 'الحفظ التلقائي متوقف'}
                        >
                            <span>الحفظ التلقائي</span>
                            {autoSave ? <ToggleRight size={18} /> : <ToggleLeft size={18} />}
                        </button>

                        <button
                            type="button"
                            onClick={handleAutoSchedule}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors"
                            title="توزيع المواد تلقائياً على الأيام المضافة (يفصل المواد الأساسية بيوم فراغ ويستخدم أوقاتاً افتراضية)"
                        >
                            <Wand size={14} className="text-slate-500" />
                            <span>توزيع مواد تلقائي</span>
                        </button>

                        <button
                            type="button"
                            onClick={() => setIsImportModalOpen(true)}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors"
                            title="استيراد جدول من Excel/CSV أو نسخ جدول سابق"
                        >
                            <Upload size={14} className="text-emerald-700 dark:text-emerald-400" />
                            <span>استيراد Excel</span>
                        </button>

                        {examSchedule.status !== 'archived' && (
                            <button
                                type="button"
                                onClick={() => handleStatusChange('archived')}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs font-semibold transition-colors"
                                title="أرشفة الجدول"
                            >
                                <Archive size={14} />
                                <span>أرشفة</span>
                            </button>
                        )}

                        <button
                            type="button"
                            onClick={() => setIsExportModalOpen(true)}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-900 dark:bg-slate-700 hover:bg-slate-800 text-white text-xs font-bold transition-colors"
                        >
                            <Printer size={14} />
                            <span>طباعة / تصدير</span>
                        </button>
                    </div>
                </div>

                {/* Bottom Row: Controls */}
                <div className="erp-card p-4 flex flex-col gap-4">
                    {/* Search and View Mode */}
                    <div className="flex flex-col lg:flex-row items-center justify-between gap-4">
                        {/* Search Bar */}
                        <div className="relative w-full lg:w-96">
                            <div className="absolute inset-y-0 right-0 flex items-center pr-4 pointer-events-none">
                                <Search size={18} className="text-slate-400" />
                            </div>
                            <input
                                type="search"
                                className="block w-full p-2.5 pr-11 text-sm font-bold text-slate-800 border border-slate-200 rounded-xl bg-white focus:bg-white focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 dark:bg-slate-800 dark:border-slate-700 dark:placeholder-slate-400 dark:text-white dark:focus:ring-primary-500/20 dark:focus:border-primary-500 transition-all shadow-sm"
                                placeholder="ابحث عن مادة، قاعة، أو مراقب..."
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                            />
                        </div>

                        {/* View Mode Toggle */}
                        <div className="bg-white/80 dark:bg-slate-800/80 p-1.5 rounded-xl flex items-center gap-1 border border-slate-200/80 dark:border-slate-700/80 shadow-sm w-full lg:w-auto shrink-0 justify-center backdrop-blur-md">
                            <button 
                                onClick={() => setViewMode('grid')}
                                className={`flex items-center justify-center gap-2 px-5 py-2 rounded-lg text-sm font-bold transition-all ${viewMode === 'grid' ? 'bg-white dark:bg-slate-700 text-primary-600 dark:text-primary-400 shadow-sm border border-slate-200/50 dark:border-slate-600/50 scale-105' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700'}`}
                            >
                                <CalendarIcon size={16} />
                                عرض شبكي
                            </button>
                            <button 
                                onClick={() => setViewMode('timeline')}
                                className={`flex items-center justify-center gap-2 px-5 py-2 rounded-lg text-sm font-bold transition-all ${viewMode === 'timeline' ? 'bg-white dark:bg-slate-700 text-primary-600 dark:text-primary-400 shadow-sm border border-slate-200/50 dark:border-slate-600/50 scale-105' : 'text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700'}`}
                            >
                                <Clock size={16} />
                                المخطط الزمني
                            </button>
                        </div>
                    </div>

                    {/* Premium Floating Stage Tabs */}
                    <div className="flex justify-center w-full overflow-x-auto pb-2 hide-scrollbar">
                        <div className="bg-white/80 dark:bg-slate-800/80 p-1.5 rounded-2xl flex items-center flex-nowrap gap-2 border border-slate-200/80 dark:border-slate-700/80 shadow-sm backdrop-blur-md min-w-max mx-auto">
                            <button 
                                onClick={() => setActiveStage('كل المراحل')}
                                className={`flex items-center justify-center gap-2 whitespace-nowrap px-6 py-2.5 rounded-xl text-sm font-black transition-all duration-300 ${activeStage === 'كل المراحل' ? 'bg-gradient-to-l from-primary-500 to-primary-600 text-white shadow-[0_4px_15px_-3px_rgba(107,155,55,0.4)] scale-105' : 'text-slate-600 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 hover:scale-105'}`}
                            >
                                <Layers size={18} />
                                كل المراحل
                            </button>
                            {uniqueStages.map(stage => (
                                <button 
                                    key={stage}
                                    onClick={() => setActiveStage(stage)}
                                    className={`flex items-center justify-center gap-2 whitespace-nowrap px-6 py-2.5 rounded-xl text-sm font-black transition-all duration-300 ${activeStage === stage ? 'bg-gradient-to-l from-primary-500 to-primary-600 text-white shadow-[0_4px_15px_-3px_rgba(107,155,55,0.4)] scale-105' : 'text-slate-600 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 hover:scale-105'}`}
                                >
                                    {getStageIcon(stage)}
                                    {stage}
                                </button>
                            ))}
                        </div>
                    </div>
                </div>
            </div>

            {viewMode === 'grid' ? (
                <div className="relative rounded-3xl bg-white dark:bg-slate-800 shadow-[0_8px_30px_rgb(0,0,0,0.06)] dark:shadow-[0_8px_30px_rgb(0,0,0,0.1)] border border-slate-200/60 dark:border-slate-700/60 overflow-hidden bg-[radial-gradient(#f1f5f9_1px,transparent_1px)] dark:bg-[radial-gradient(#1e293b_1px,transparent_1px)] [background-size:20px_20px]">
                    <div className="overflow-x-auto custom-scrollbar">
                        <table className="w-full text-sm text-right border-collapse min-w-max bg-transparent">
                            <thead>
                                <tr>
                                    <th className="p-6 font-black text-slate-500 dark:text-slate-400 border-b-2 border-l border-slate-200 dark:border-slate-700/50 w-[180px] sticky right-0 bg-white/95 dark:bg-slate-900/95 backdrop-blur-xl z-20 shadow-[4px_0_15px_-3px_rgba(0,0,0,0.05)]">
                                        <div className="flex flex-col items-start gap-1">
                                            <CalendarIcon size={24} className="text-primary-500 dark:text-primary-400 mb-1" />
                                            <span className="text-xs uppercase tracking-wider text-slate-400 dark:text-slate-500">التاريخ / الصف</span>
                                        </div>
                                    </th>
                                    {filteredGrades.map(grade => (
                                        <th key={grade.id} className="px-3 py-2.5 border-b border-l border-slate-200 dark:border-slate-700/80 align-middle bg-slate-50 dark:bg-slate-800/80 min-w-[205px]">
                                            <div className="flex items-center gap-2.5">
                                                <div className="w-7 h-7 rounded-md bg-emerald-700/10 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30 flex items-center justify-center font-bold text-xs shrink-0">
                                                    {grade.name.charAt(0)}
                                                </div>
                                                <div className="min-w-0">
                                                    <div className="font-bold text-slate-800 dark:text-white text-xs truncate">{grade.name}</div>
                                                    <div className="text-[10px] text-slate-500 dark:text-slate-400 font-medium inline-flex items-center gap-1">
                                                        <Users size={10} /> {grade.divisions.length} شعب
                                                    </div>
                                                </div>
                                            </div>
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {dates.length === 0 ? (
                                    <tr>
                                        <td colSpan={filteredGrades.length + 1} className="p-10">
                                            <div className="flex flex-col items-center justify-center text-center">
                                                <div className="w-12 h-12 bg-slate-100 dark:bg-slate-800 rounded-lg flex items-center justify-center mb-3 border border-slate-200 dark:border-slate-700">
                                                    <CalendarIcon size={22} className="text-slate-400" />
                                                </div>
                                                <h3 className="text-sm font-bold text-slate-800 dark:text-white mb-1">لا توجد أيام في الجدول بعد</h3>
                                                <p className="text-slate-500 dark:text-slate-400 max-w-sm mb-4 text-xs">أضف اليوم الأول للبدء في توزيع المواد الدراسية على الصفوف والقاعات.</p>
                                                <div className="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 px-3 py-2 rounded-md text-xs font-bold flex items-center gap-2">
                                                    <span>اختر تاريخاً:</span>
                                                    <FlatpickrInput
                                                        type="date"
                                                        className="!border-none !bg-transparent !focus:ring-0 !text-xs !font-bold !w-32 !p-0 !cursor-pointer dark:!text-white !shadow-none min-h-[auto]"
                                                        value={newDateValue}
                                                        onChange={handleDateInput}
                                                        placeholder="حدد التاريخ..."
                                                        options={{
                                                            minDate: examSchedule.period?.fill_start_date,
                                                            maxDate: examSchedule.period?.fill_end_date
                                                        }}
                                                    />
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                ) : dates.map((date) => (
                                    <tr key={date} className="group/row border-b border-slate-200/80 dark:border-slate-700/60 hover:bg-slate-50/40 dark:hover:bg-slate-800/30 transition-colors">
                                        <td className="px-3 py-3 border-l border-slate-200 dark:border-slate-700/80 sticky right-0 bg-white dark:bg-slate-900 z-10 align-top min-w-[130px]">
                                            <div className="flex flex-col gap-1">
                                                <span className="font-bold text-slate-900 dark:text-white text-sm">{dayjs(date).locale('ar').format('dddd')}</span>
                                                <span className="text-emerald-700 dark:text-emerald-400 font-semibold text-[11px] bg-emerald-50 dark:bg-emerald-900/20 px-2 py-0.5 rounded w-fit border border-emerald-200/60 dark:border-emerald-800/40 tabular-nums">{date}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => removeDate(date)}
                                                    className="mt-2 text-[11px] font-semibold text-red-600/80 hover:text-red-700 inline-flex items-center gap-1 hover:bg-red-50 dark:hover:bg-red-900/20 px-1.5 py-1 rounded transition-colors w-fit"
                                                >
                                                    <Trash2 size={12} /> حذف اليوم
                                                </button>
                                            </div>
                                        </td>

                                        {filteredGrades.map(grade => {
                                            const groups = getGroupedItemsForCell(date, grade.id);
                                            const scheduledDivisions = new Set();
                                            groups.forEach(g => g.items.forEach(i => scheduledDivisions.add(i.division_id)));
                                            const hasAvailableDivisions = scheduledDivisions.size < grade.divisions.length;

                                            return (
                                                <td key={grade.id} className="p-2.5 border-l border-slate-200/80 dark:border-slate-700/60 align-top">
                                                    <div className="flex flex-col gap-2">
                                                        {groups.map((group, idx) => {
                                                            const colorClass = getSubjectLightColor(group.subject_id);
                                                            const badgeColor = getSubjectColor(group.subject_id);
                                                            const isMatch = checkMatch(group);
                                                            const conflicts = getConflicts(group, date);
                                                            const hasConflict = conflicts.length > 0;
                                                            const dimmingClasses = !isMatch && searchQuery ? 'opacity-25 grayscale' : (searchQuery ? 'ring-1 ring-primary-500' : '');
                                                            const conflictClasses = hasConflict ? '!border-red-400 dark:!border-red-500 !bg-red-50 dark:!bg-red-900/25' : '';

                                                            return (
                                                                <div key={idx} className={`relative group/card rounded-lg p-2.5 border transition-colors ${hasConflict ? conflictClasses : colorClass} ${dimmingClasses}`}>
                                                                    {hasConflict && (
                                                                        <div className="absolute -top-2 -right-2 z-30 flex items-center justify-center w-5 h-5 bg-red-600 text-white rounded-full group/tooltip cursor-help" title={conflicts.join(' | ')}>
                                                                            <AlertCircle size={12} />
                                                                            <div className="absolute right-full mr-2 top-1/2 -translate-y-1/2 w-56 p-2.5 bg-slate-900 text-white text-[11px] font-medium rounded-md opacity-0 group-hover/tooltip:opacity-100 pointer-events-none transition-opacity shadow-lg border border-slate-700 z-50 text-right">
                                                                                <div className="text-red-400 font-bold mb-1">تعارض في الجدول:</div>
                                                                                <ul className="list-disc pr-3 space-y-0.5 text-slate-200">
                                                                                    {conflicts.map((c, i) => <li key={i}>{c}</li>)}
                                                                                </ul>
                                                                            </div>
                                                                        </div>
                                                                    )}

                                                                    <div className="flex items-start justify-between gap-1.5 mb-1.5">
                                                                        <div className="flex items-center gap-1.5 min-w-0">
                                                                            <div className={`w-5 h-5 rounded flex items-center justify-center shrink-0 ${badgeColor}`}>
                                                                                {renderSubjectIcon(group.subject_icon, 12)}
                                                                            </div>
                                                                            <h4 className="font-bold text-xs text-slate-900 dark:text-white truncate">{group.subject_name}</h4>
                                                                        </div>

                                                                        <div className="flex gap-1 shrink-0">
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => openDrawer(date, grade, group)}
                                                                                className="text-slate-500 hover:text-primary-600 bg-white/80 dark:bg-slate-800 p-1 rounded border border-slate-200/70 dark:border-slate-700 transition-colors"
                                                                                title="تعديل"
                                                                            >
                                                                                <Edit3 size={12} />
                                                                            </button>
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => deleteGroup(group)}
                                                                                className="text-red-500 hover:text-red-700 bg-white/80 dark:bg-slate-800 p-1 rounded border border-slate-200/70 dark:border-slate-700 transition-colors"
                                                                                title="حذف"
                                                                            >
                                                                                <X size={12} />
                                                                            </button>
                                                                        </div>
                                                                    </div>

                                                                    {((group.start_time || group.end_time) || group.room || group.proctors?.length > 0) && (
                                                                        <div className="space-y-1 text-[11px] text-slate-700 dark:text-slate-300 mb-1.5">
                                                                            {(group.start_time || group.end_time) && (
                                                                                <div className="flex items-center gap-1.5 tabular-nums">
                                                                                    <Clock size={11} className="text-slate-400 shrink-0" />
                                                                                    <span>{group.start_time?.substring(0,5) || '?'} - {group.end_time?.substring(0,5) || '?'}</span>
                                                                                </div>
                                                                            )}
                                                                            {group.room && (
                                                                                <div className="flex items-center gap-1.5 min-w-0">
                                                                                    <MapPin size={11} className="text-slate-400 shrink-0" />
                                                                                    <span className="truncate">{group.room}</span>
                                                                                </div>
                                                                            )}
                                                                            {group.proctors?.length > 0 && (
                                                                                <div className="flex items-center gap-1.5 min-w-0">
                                                                                    <Users size={11} className="text-slate-400 shrink-0" />
                                                                                    <span className="truncate">{group.proctors.map(p => p.name.split(' ')[0]).join('، ')}</span>
                                                                                </div>
                                                                            )}
                                                                        </div>
                                                                    )}

                                                                    <div className="flex flex-wrap gap-1 pt-1.5 border-t border-black/5 dark:border-white/10">
                                                                        {group.items.map(i => (
                                                                            <span key={i.id} className="text-[10px] font-bold px-1.5 py-0.5 rounded bg-white/90 dark:bg-slate-800/90 border border-slate-200/60 dark:border-slate-700/60 text-slate-700 dark:text-slate-300">
                                                                                {i.division_name}
                                                                            </span>
                                                                        ))}
                                                                    </div>

                                                                    {group.syllabus && (
                                                                        <div className="mt-1.5 text-[10px] text-slate-600 dark:text-slate-300 bg-white/70 dark:bg-slate-900/50 px-2 py-1 rounded border border-black/5 dark:border-white/10 line-clamp-1 hover:line-clamp-none cursor-help" title={group.syllabus}>
                                                                            <span className="font-bold">المقرر: </span>{group.syllabus}
                                                                        </div>
                                                                    )}
                                                                </div>
                                                            );
                                                        })}

                                                        <button
                                                            type="button"
                                                            onClick={() => openDrawer(date, grade)}
                                                            className="w-full py-2 px-2 flex items-center justify-center gap-1.5 text-[11px] font-bold text-slate-500 hover:text-emerald-700 dark:hover:text-emerald-400 border border-dashed border-slate-300 dark:border-slate-700 hover:border-emerald-500 hover:bg-emerald-50/50 dark:hover:bg-emerald-900/10 rounded-md transition-colors"
                                                        >
                                                            <Plus size={13} />
                                                            {hasAvailableDivisions ? 'إضافة مادة' : 'إضافة فترة أخرى'}
                                                        </button>
                                                    </div>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            ) : (
                <TimelineView 
                    dates={dates} 
                    grades={filteredGrades} 
                    getGroupedItemsForCell={getGroupedItemsForCell}
                    getSubjectLightColor={getSubjectLightColor}
                    searchQuery={searchQuery}
                    checkMatch={checkMatch}
                    getConflicts={getConflicts}
                />
            )}

            {/* Slide-over Drawer for Adding/Editing */}
                <Transition show={isSlideOverOpen} as={React.Fragment}>
                    <Dialog as="div" className="relative z-50" onClose={() => setIsSlideOverOpen(false)}>
                        <Transition.Child
                            as={React.Fragment}
                            enter="ease-out duration-300"
                            enterFrom="opacity-0"
                            enterTo="opacity-100"
                            leave="ease-in duration-200"
                            leaveFrom="opacity-100"
                            leaveTo="opacity-0"
                        >
                            <div className="fixed inset-0 bg-slate-900/40 backdrop-blur-sm transition-opacity" />
                        </Transition.Child>

                        <div className="fixed inset-0 z-10 overflow-y-auto">
                            <div className="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                                <Transition.Child
                                    as={React.Fragment}
                                    enter="ease-out duration-300"
                                    enterFrom="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                                    enterTo="opacity-100 translate-y-0 sm:scale-100"
                                    leave="ease-in duration-200"
                                    leaveFrom="opacity-100 translate-y-0 sm:scale-100"
                                    leaveTo="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                                >
                                    <Dialog.Panel className="relative transform overflow-hidden rounded-[10px] bg-white dark:bg-slate-900 text-right shadow-lg transition-all sm:my-6 w-full max-w-4xl border border-slate-200 dark:border-slate-700">
                                        {/* Compact Enterprise Header */}
                                        <div className="px-5 py-3.5 bg-slate-50 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between gap-3">
                                            <div className="flex flex-wrap items-center gap-2 min-w-0">
                                                <Dialog.Title className="text-sm font-bold text-slate-900 dark:text-white">
                                                    {editingItemGroup ? 'تعديل الاختبار' : 'إضافة اختبار جديد'}
                                                </Dialog.Title>
                                                {activeCell && (
                                                    <>
                                                        <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 dark:border-emerald-700/50 dark:bg-emerald-900/30 dark:text-emerald-300 text-[11px] font-bold tabular-nums">
                                                            {activeCell.date}
                                                        </span>
                                                        <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 dark:border-slate-600 dark:bg-slate-700 dark:text-slate-200 text-[11px] font-bold">
                                                            {activeCell.grade?.name}
                                                        </span>
                                                    </>
                                                )}
                                            </div>
                                            <button
                                                type="button"
                                                className="p-1.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-500 hover:text-red-600 hover:border-red-200 transition-colors"
                                                onClick={() => setIsSlideOverOpen(false)}
                                            >
                                                <X size={16} />
                                            </button>
                                        </div>

                                        {/* Card-Based Interactive Form Body */}
                                        <div className="p-5 max-h-[76vh] overflow-y-auto custom-scrollbar">
                                            {drawerError && (
                                                <div className="mb-4 rounded-lg border border-red-300 dark:border-red-700 bg-red-50 dark:bg-red-950/60 px-3.5 py-2.5 flex items-start gap-2 text-xs font-bold text-red-800 dark:text-red-200">
                                                    <AlertCircle size={16} className="text-red-600 dark:text-red-400 shrink-0 mt-0.5" />
                                                    <span className="flex-1 leading-relaxed">{drawerError}</span>
                                                    <button type="button" onClick={() => setDrawerError('')} className="text-red-500 hover:text-red-700 shrink-0">
                                                        <X size={14} />
                                                    </button>
                                                </div>
                                            )}
                                            <form id="drawer-form" onSubmit={saveCellData} className="space-y-4">

                                                {/* Step 1: Subject Cards Grid (with quick search) */}
                                                <div className="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/30 p-3.5">
                                                    <div className="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                                                        <label className="text-xs font-bold text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                                            <BookOpen size={14} className="text-emerald-700 dark:text-emerald-400" />
                                                            1. اختر المادة الدراسية *
                                                        </label>
                                                        <div className="relative w-48">
                                                            <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                                            <input
                                                                type="text"
                                                                value={subjectSearch}
                                                                onChange={(e) => setSubjectSearch(e.target.value)}
                                                                placeholder="بحث عن مادة..."
                                                                className="erp-input w-full !py-1 pr-7 pl-2 text-[11px]"
                                                            />
                                                        </div>
                                                    </div>
                                                    {(() => {
                                                        const gradeSubIds = new Set((activeCell?.grade?.subjects || []).map(s => s.id));
                                                        const pool = (activeCell?.grade?.subjects?.length > 0 ? activeCell.grade.subjects : subjects)
                                                            .filter(s => !subjectSearch.trim() || s.name.toLowerCase().includes(subjectSearch.trim().toLowerCase()));
                                                        return (
                                                            <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2 max-h-48 overflow-y-auto custom-scrollbar pr-0.5">
                                                                {pool.map(s => {
                                                                    const isSelected = String(formData.subject_id) === String(s.id);
                                                                    const subjectIconName = s.icon || subjects.find(x => x.id === s.id)?.icon || 'BookOpen';
                                                                    return (
                                                                        <button
                                                                            key={s.id}
                                                                            type="button"
                                                                            onClick={() => setFormData({ ...formData, subject_id: s.id })}
                                                                            className={`group px-2.5 py-2 rounded-lg border text-right transition-colors flex items-center gap-2.5 ${
                                                                                isSelected
                                                                                    ? 'bg-emerald-50 dark:bg-emerald-900/30 border-emerald-600 ring-1 ring-emerald-600 text-emerald-900 dark:text-emerald-200'
                                                                                    : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-emerald-400 hover:bg-slate-50/70 dark:hover:bg-slate-800/70'
                                                                            }`}
                                                                        >
                                                                            <div className={`w-8 h-8 rounded-md flex items-center justify-center shrink-0 border transition-colors ${
                                                                                isSelected
                                                                                    ? 'bg-emerald-700 border-emerald-700 text-white'
                                                                                    : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-emerald-700 dark:text-emerald-400 group-hover:border-emerald-300'
                                                                            }`}>
                                                                                {renderSubjectIcon(subjectIconName, 15)}
                                                                            </div>
                                                                            <span className="text-xs font-bold truncate flex-1">{s.name}</span>
                                                                            {isSelected && <CheckCircle2 size={14} className="text-emerald-700 dark:text-emerald-400 shrink-0" />}
                                                                        </button>
                                                                    );
                                                                })}
                                                                {pool.length === 0 && (
                                                                    <div className="col-span-full py-3 text-center text-xs text-slate-400">
                                                                        لا توجد مادة مطابقة للبحث
                                                                    </div>
                                                                )}
                                                            </div>
                                                        );
                                                    })()}
                                                </div>

                                                {/* Step 2: Divisions (with live student count) + Times */}
                                                <div className="grid grid-cols-1 lg:grid-cols-12 gap-3">
                                                    <div className="lg:col-span-8 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/30 p-3.5">
                                                        <div className="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                                                            <label className="text-xs font-bold text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                                                <Users size={14} className="text-emerald-700 dark:text-emerald-400" />
                                                                2. الشعب المستهدفة *
                                                                <span className="px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-900/30 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-700/50 text-[11px] tabular-nums">
                                                                    إجمالي الطلاب: {selectedStudentsCount} طالب
                                                                </span>
                                                            </label>
                                                            <button
                                                                type="button"
                                                                className="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 hover:underline"
                                                                onClick={() => setFormData({ ...formData, division_ids: activeCell?.grade?.divisions.map(d => d.id) || [] })}
                                                            >
                                                                تحديد الكل
                                                            </button>
                                                        </div>
                                                        <div className="flex flex-wrap gap-2">
                                                            {activeCell?.grade?.divisions.map(div => {
                                                                const isSelected = formData.division_ids.includes(div.id);
                                                                const count = Number(div.students_count || 0);
                                                                return (
                                                                    <button
                                                                        key={div.id}
                                                                        type="button"
                                                                        onClick={() => toggleDivisionSelection(div.id)}
                                                                        className={`px-3 py-1.5 rounded-md border text-xs font-bold transition-colors flex items-center gap-2 ${
                                                                            isSelected
                                                                                ? 'bg-emerald-700 border-emerald-700 text-white'
                                                                                : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:border-emerald-400'
                                                                        }`}
                                                                    >
                                                                        <span>{div.name}</span>
                                                                        <span className={`px-1.5 py-0.5 rounded text-[10px] tabular-nums ${
                                                                            isSelected ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'
                                                                        }`}>
                                                                            {count} طالب
                                                                        </span>
                                                                    </button>
                                                                );
                                                            })}
                                                        </div>
                                                        {formData.division_ids.length === 0 && (
                                                            <div className="mt-2 flex items-center gap-1.5 text-[11px] font-semibold text-amber-700 dark:text-amber-400">
                                                                <AlertCircle size={13} /> يرجى تحديد شعبة واحدة على الأقل
                                                            </div>
                                                        )}
                                                    </div>

                                                    <div className="lg:col-span-4 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/30 p-3.5">
                                                        <label className="text-xs font-bold text-slate-800 dark:text-slate-200 flex items-center gap-1.5 mb-2.5">
                                                            <Clock size={14} className="text-emerald-700 dark:text-emerald-400" />
                                                            وقت الاختبار
                                                        </label>
                                                        <div className="grid grid-cols-2 gap-2">
                                                            <div>
                                                                <span className="block text-[10px] text-slate-500 mb-1">من</span>
                                                                <FlatpickrInput
                                                                    type="time"
                                                                    options={{ enableTime: true, noCalendar: true, dateFormat: "H:i", time_24hr: true }}
                                                                    className="erp-input w-full text-center text-xs font-bold tabular-nums !py-1.5"
                                                                    value={formData.start_time}
                                                                    onChange={val => setFormData({ ...formData, start_time: val })}
                                                                    placeholder="08:00"
                                                                />
                                                            </div>
                                                            <div>
                                                                <span className="block text-[10px] text-slate-500 mb-1">إلى</span>
                                                                <FlatpickrInput
                                                                    type="time"
                                                                    options={{ enableTime: true, noCalendar: true, dateFormat: "H:i", time_24hr: true }}
                                                                    className="erp-input w-full text-center text-xs font-bold tabular-nums !py-1.5"
                                                                    value={formData.end_time}
                                                                    onChange={val => setFormData({ ...formData, end_time: val })}
                                                                    placeholder="09:30"
                                                                />
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                {/* Step 3: Hall Cards Grid with Real-Time Capacity Accounting */}
                                                <div className="rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/30 p-3.5 space-y-3">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <label className="text-xs font-bold text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                                            <MapPin size={14} className="text-emerald-700 dark:text-emerald-400" />
                                                            3. اختر قاعات الاختبار (يدعم الدمج وتعدد القاعات)
                                                        </label>
                                                        {halls.length > 0 && (
                                                            <div className="relative w-48">
                                                                <Search size={13} className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                                                <input
                                                                    type="text"
                                                                    value={hallSearch}
                                                                    onChange={(e) => setHallSearch(e.target.value)}
                                                                    placeholder="بحث عن قاعة..."
                                                                    className="erp-input w-full !py-1 pr-7 pl-2 text-[11px]"
                                                                />
                                                            </div>
                                                        )}
                                                    </div>

                                                    {/* Live Capacity Status Bar */}
                                                    {halls.length > 0 && (
                                                        <div className={`rounded-md border px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs ${
                                                            (formData.hall_ids || []).length === 0
                                                                ? 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'
                                                                : selectedHallsCapacity >= selectedStudentsCount
                                                                    ? 'bg-emerald-50 dark:bg-emerald-900/25 border-emerald-200 dark:border-emerald-700/60 text-emerald-800 dark:text-emerald-300'
                                                                    : 'bg-red-50 dark:bg-red-900/25 border-red-200 dark:border-red-700/60 text-red-700 dark:text-red-300'
                                                        }`}>
                                                            <div className="flex flex-wrap items-center gap-3 tabular-nums font-bold">
                                                                <span>الطلاب المختارون: <strong>{selectedStudentsCount}</strong></span>
                                                                <span>•</span>
                                                                <span>السعة المتاحة المختارة: <strong>{selectedHallsCapacity}</strong> مقعد</span>
                                                            </div>
                                                            {(formData.hall_ids || []).length > 0 && (
                                                                <span className="font-bold text-[11px]">
                                                                    {selectedHallsCapacity >= selectedStudentsCount
                                                                        ? `السعة كافية (+${selectedHallsCapacity - selectedStudentsCount} مقعد متبقي)`
                                                                        : `عجز ${selectedStudentsCount - selectedHallsCapacity} مقعد — اختر قاعة إضافية`}
                                                                </span>
                                                            )}
                                                        </div>
                                                    )}

                                                    {halls.length > 0 ? (
                                                        <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 max-h-48 overflow-y-auto custom-scrollbar pr-0.5">
                                                            {halls
                                                                .filter(h => !hallSearch.trim() || `${h.name} ${h.building || ''} ${h.code || ''}`.toLowerCase().includes(hallSearch.trim().toLowerCase()))
                                                                .map(h => {
                                                                    const isSelected = (formData.hall_ids || []).includes(h.id);
                                                                    const usable = Number(h.effective_capacity || h.capacity || 0);
                                                                    const booked = hallSlotOccupancy.booked[h.id] || 0;
                                                                    const remaining = Math.max(0, usable - booked);
                                                                    const blockedBySingleGrade = !h.allow_mixed_grades && hallSlotOccupancy.lockedSingleGrade[h.id];
                                                                    const isFull = remaining === 0 || blockedBySingleGrade;
                                                                    const pct = usable > 0 ? Math.min(100, Math.round((booked / usable) * 100)) : 0;

                                                                    return (
                                                                        <button
                                                                            key={h.id}
                                                                            type="button"
                                                                            disabled={isFull && !isSelected}
                                                                            onClick={() => toggleHallSelection(h.id)}
                                                                            className={`p-2.5 rounded-md border text-right transition-colors flex flex-col gap-1.5 ${
                                                                                isSelected
                                                                                    ? 'bg-emerald-50 dark:bg-emerald-900/30 border-emerald-600 ring-1 ring-emerald-600'
                                                                                    : isFull
                                                                                        ? 'bg-slate-100 dark:bg-slate-800/60 border-slate-200 dark:border-slate-700 opacity-55 cursor-not-allowed'
                                                                                        : 'bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 hover:border-emerald-400'
                                                                            }`}
                                                                        >
                                                                            <div className="flex items-center justify-between gap-1.5 w-full">
                                                                                <span className="font-bold text-xs text-slate-900 dark:text-white truncate">{h.name}</span>
                                                                                <span className={`px-1.5 py-0.5 rounded text-[10px] font-bold shrink-0 ${
                                                                                    h.allow_mixed_grades
                                                                                        ? 'bg-emerald-100/80 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300'
                                                                                        : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                                                                                }`}>
                                                                                    {h.allow_mixed_grades ? 'مشترك' : 'صف واحد'}
                                                                                </span>
                                                                            </div>

                                                                            <div className="flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-300 tabular-nums w-full">
                                                                                <span>
                                                                                    {blockedBySingleGrade
                                                                                        ? 'محجوزة لصف آخر'
                                                                                        : `متاح ${remaining} / ${usable} مقعد`}
                                                                                </span>
                                                                                {booked > 0 && !blockedBySingleGrade && (
                                                                                    <span className="text-[10px] text-amber-700 dark:text-amber-400">محجوز {booked}</span>
                                                                                )}
                                                                            </div>

                                                                            <div className="w-full h-1.5 bg-slate-200 dark:bg-slate-700 rounded overflow-hidden">
                                                                                <div
                                                                                    className={`h-full transition-all ${pct >= 90 ? 'bg-red-500' : pct > 0 ? 'bg-amber-500' : 'bg-emerald-600'}`}
                                                                                    style={{ width: `${pct}%` }}
                                                                                />
                                                                            </div>
                                                                        </button>
                                                                    );
                                                                })}
                                                        </div>
                                                    ) : (
                                                        <input
                                                            type="text"
                                                            placeholder="لا توجد قاعات مسجلة بعد — اكتب اسم القاعة يدوياً أو أضفها من صفحة قاعات الاختبارات"
                                                            className="erp-input w-full text-xs"
                                                            value={formData.room}
                                                            onChange={e => setFormData({ ...formData, room: e.target.value })}
                                                        />
                                                    )}
                                                </div>

                                                {/* Step 4: Proctors + Syllabus */}
                                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                                    <div>
                                                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">
                                                            المعلمون المراقبون (اختياري)
                                                        </label>
                                                        <SelectInput
                                                            isMulti={true}
                                                            options={teachers.map(t => ({ value: t.id, label: t.name }))}
                                                            value={formData.proctor_ids}
                                                            onChange={val => setFormData({ ...formData, proctor_ids: val })}
                                                            placeholder="اختر المراقبين..."
                                                            className="w-full"
                                                        />
                                                    </div>
                                                    <div>
                                                        <label className="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">
                                                            المقرر المطلوب (اختياري)
                                                        </label>
                                                        <textarea
                                                            rows={2}
                                                            className="erp-input w-full text-xs resize-none"
                                                            placeholder="مثال: الوحدات من 1 إلى 3، الصفحات 10 إلى 50..."
                                                            value={formData.syllabus}
                                                            onChange={e => setFormData({ ...formData, syllabus: e.target.value })}
                                                        />
                                                    </div>
                                                </div>
                                            </form>
                                        </div>

                                        {/* Compact Footer */}
                                        <div className="px-5 py-3.5 border-t border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between gap-2">
                                            <div className="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                                                {(formData.hall_ids || []).length > 0
                                                    ? `القاعات المختارة: ${(formData.hall_ids || []).length} (${selectedHallsCapacity} مقعد متاح)`
                                                    : 'يمكنك اختيار القاعات الآن أو لاحقاً من شاشة التوزيع'}
                                            </div>
                                            <div className="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => setIsSlideOverOpen(false)}
                                                    className="erp-btn border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 px-4 py-2 text-xs font-bold"
                                                >
                                                    إلغاء
                                                </button>
                                                <button
                                                    type="submit"
                                                    form="drawer-form"
                                                    className="erp-btn bg-emerald-700 hover:bg-emerald-800 text-white px-5 py-2 text-xs font-bold"
                                                >
                                                    {editingItemGroup ? 'حفظ التعديلات' : 'اعتماد الاختبار'}
                                                </button>
                                            </div>
                                        </div>
                                    </Dialog.Panel>
                                </Transition.Child>
                            </div>
                        </div>
                    </Dialog>
                </Transition>

                {/* Print Settings Modal - Smart Export Studio */}
                <Transition appear show={isExportModalOpen} as={React.Fragment}>
                    <Dialog as="div" className="relative z-[100]" onClose={() => setIsExportModalOpen(false)}>
                        <Transition.Child
                            as={React.Fragment}
                            enter="ease-out duration-300"
                            enterFrom="opacity-0"
                            enterTo="opacity-100"
                            leave="ease-in duration-200"
                            leaveFrom="opacity-100"
                            leaveTo="opacity-0"
                        >
                            <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm" />
                        </Transition.Child>

                        <div className="fixed inset-0 overflow-y-auto">
                            <div className="flex min-h-full items-center justify-center p-4 text-center">
                                <Transition.Child
                                    as={React.Fragment}
                                    enter="ease-out duration-300"
                                    enterFrom="opacity-0 scale-95 translate-y-4"
                                    enterTo="opacity-100 scale-100 translate-y-0"
                                    leave="ease-in duration-200"
                                    leaveFrom="opacity-100 scale-100 translate-y-0"
                                    leaveTo="opacity-0 scale-95 translate-y-4"
                                >
                                    <Dialog.Panel className="w-full max-w-md transform overflow-hidden rounded-[10px] bg-white dark:bg-slate-900 text-right align-middle shadow-lg transition-all border border-slate-200 dark:border-slate-700">
                                        <div className="bg-slate-50 dark:bg-slate-800/60 px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center gap-3">
                                            <div className="w-10 h-10 bg-white dark:bg-slate-900 rounded-md flex items-center justify-center border border-slate-200 dark:border-slate-700 shrink-0">
                                                <Printer size={20} className="text-emerald-700 dark:text-emerald-400" />
                                            </div>
                                            <div>
                                                <Dialog.Title as="h3" className="text-sm font-bold text-slate-900 dark:text-white">
                                                    طباعة وتصدير الجدول
                                                </Dialog.Title>
                                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                                    اختر الأعمدة الظاهرة في نسخة الطباعة أو ملف Excel
                                                </p>
                                            </div>
                                        </div>

                                        <div className="p-6 space-y-4 bg-white dark:bg-slate-900">
                                            {/* Proctors Toggle */}
                                            <div 
                                                className="flex items-center justify-between p-4 rounded-2xl border-2 border-slate-100 dark:border-slate-800 hover:border-primary-200 dark:hover:border-primary-900/50 transition-colors cursor-pointer"
                                                onClick={() => setExportSettings(s => ({...s, showProctors: !s.showProctors}))}
                                            >
                                                <div className="flex items-center gap-3">
                                                    <div className="p-2 bg-amber-50 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 rounded-xl">
                                                        <Users size={20} />
                                                    </div>
                                                    <div className="text-right">
                                                        <div className="font-bold text-slate-700 dark:text-slate-200">أسماء المراقبين</div>
                                                        <div className="text-xs text-slate-500 font-medium mt-0.5">إظهار اللجان والمعلمين</div>
                                                    </div>
                                                </div>
                                                <div className={`text-3xl transition-colors ${exportSettings.showProctors ? 'text-primary-500' : 'text-slate-300 dark:text-slate-700'}`}>
                                                    {exportSettings.showProctors ? <ToggleRight size={36} className="fill-primary-500 text-white" /> : <ToggleLeft size={36} />}
                                                </div>
                                            </div>

                                            {/* Rooms Toggle */}
                                            <div 
                                                className="flex items-center justify-between p-4 rounded-2xl border-2 border-slate-100 dark:border-slate-800 hover:border-primary-200 dark:hover:border-primary-900/50 transition-colors cursor-pointer"
                                                onClick={() => setExportSettings(s => ({...s, showRooms: !s.showRooms}))}
                                            >
                                                <div className="flex items-center gap-3">
                                                    <div className="p-2 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 rounded-xl">
                                                        <MapPin size={20} />
                                                    </div>
                                                    <div className="text-right">
                                                        <div className="font-bold text-slate-700 dark:text-slate-200">أرقام القاعات</div>
                                                        <div className="text-xs text-slate-500 font-medium mt-0.5">إظهار أماكن انعقاد الاختبار</div>
                                                    </div>
                                                </div>
                                                <div className={`text-3xl transition-colors ${exportSettings.showRooms ? 'text-primary-500' : 'text-slate-300 dark:text-slate-700'}`}>
                                                    {exportSettings.showRooms ? <ToggleRight size={36} className="fill-primary-500 text-white" /> : <ToggleLeft size={36} />}
                                                </div>
                                            </div>

                                            {/* Times Toggle */}
                                            <div 
                                                className="flex items-center justify-between p-4 rounded-2xl border-2 border-slate-100 dark:border-slate-800 hover:border-primary-200 dark:hover:border-primary-900/50 transition-colors cursor-pointer"
                                                onClick={() => setExportSettings(s => ({...s, showTimes: !s.showTimes}))}
                                            >
                                                <div className="flex items-center gap-3">
                                                    <div className="p-2 bg-emerald-50 dark:bg-emerald-900/30 text-emerald-600 dark:text-emerald-400 rounded-xl">
                                                        <Clock size={20} />
                                                    </div>
                                                    <div className="text-right">
                                                        <div className="font-bold text-slate-700 dark:text-slate-200">الأوقات والفترات</div>
                                                        <div className="text-xs text-slate-500 font-medium mt-0.5">إظهار وقت البدء والانتهاء</div>
                                                    </div>
                                                </div>
                                                <div className={`text-3xl transition-colors ${exportSettings.showTimes ? 'text-primary-500' : 'text-slate-300 dark:text-slate-700'}`}>
                                                    {exportSettings.showTimes ? <ToggleRight size={36} className="fill-primary-500 text-white" /> : <ToggleLeft size={36} />}
                                                </div>
                                            </div>

                                            {/* Syllabus Toggle */}
                                            <div 
                                                className="flex items-center justify-between p-4 rounded-2xl border-2 border-slate-100 dark:border-slate-800 hover:border-primary-200 dark:hover:border-primary-900/50 transition-colors cursor-pointer"
                                                onClick={() => setExportSettings(s => ({...s, showSyllabus: !s.showSyllabus}))}
                                            >
                                                <div className="flex items-center gap-3">
                                                    <div className="p-2 bg-cyan-50 dark:bg-cyan-900/30 text-cyan-600 dark:text-cyan-400 rounded-xl">
                                                        <FileText size={20} />
                                                    </div>
                                                    <div className="text-right">
                                                        <div className="font-bold text-slate-700 dark:text-slate-200">المقرر المطلوب</div>
                                                        <div className="text-xs text-slate-500 font-medium mt-0.5">إظهار تفاصيل المنهج والصفحات</div>
                                                    </div>
                                                </div>
                                                <div className={`text-3xl transition-colors ${exportSettings.showSyllabus ? 'text-primary-500' : 'text-slate-300 dark:text-slate-700'}`}>
                                                    {exportSettings.showSyllabus ? <ToggleRight size={36} className="fill-primary-500 text-white" /> : <ToggleLeft size={36} />}
                                                </div>
                                            </div>
                                        </div>

                                        <div className="p-6 border-t border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-900 flex flex-wrap gap-3">
                                            <button 
                                                type="button" 
                                                onClick={() => setIsExportModalOpen(false)} 
                                                className="flex-1 py-3.5 rounded-2xl font-black text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 border-2 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700 transition-colors"
                                            >
                                                إلغاء
                                            </button>
                                            <button
                                                type="button"
                                                onClick={handleExportExcel}
                                                className="flex-1 py-3.5 px-4 rounded-2xl font-black text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 border-2 border-emerald-200 dark:border-emerald-500/30 hover:bg-emerald-600 hover:text-white dark:hover:bg-emerald-600 dark:hover:text-white transition-all flex items-center justify-center gap-2"
                                            >
                                                <FileSpreadsheet size={18} />
                                                تصدير Excel (.xlsx)
                                            </button>
                                            <button 
                                                type="button" 
                                                onClick={handleExport} 
                                                className="flex-[2] py-3.5 px-4 rounded-2xl font-black text-white bg-gradient-to-l from-primary-600 to-indigo-600 hover:from-primary-500 hover:to-indigo-500 shadow-[0_4px_20px_-4px_rgba(99,102,241,0.5)] transition-all active:scale-95 flex items-center justify-center gap-2"
                                            >
                                                <Download size={20} /> طباعة / PDF
                                            </button>
                                        </div>
                                    </Dialog.Panel>
                                </Transition.Child>
                            </div>
                        </div>
                    </Dialog>
                </Transition>

                <ImportModal
                    show={isImportModalOpen}
                    onClose={() => setIsImportModalOpen(false)}
                    examSchedule={examSchedule}
                    grades={grades}
                    subjects={subjects}
                    teachers={teachers}
                    holidays={holidays}
                    existingItems={localItems}
                    previousSchedules={previousSchedules}
                    onApplyToStudio={handleApplyImportedItems}
                    onSuccessToast={(message) => setToast({ message, type: 'success' })}
                />

        </AdminLayout>
    );
}
