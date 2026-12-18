import React, { useState, useMemo, useEffect } from 'react';
import { Head, router, Link, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import {
    ShieldCheck, Layers, BookOpen, Users, CheckCircle2, AlertTriangle,
    Search, Save, UserCheck, UserPlus, X, Sparkles, GraduationCap,
    Building2, Check, Filter, Star, ArrowLeftRight
} from 'lucide-react';

function VicePrincipalCard({ vp, sections }) {
    const [selectedIds, setSelectedIds] = useState(vp.assigned_section_ids || []);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setSelectedIds(vp.assigned_section_ids || []);
    }, [vp.assigned_section_ids]);

    const isDirty = useMemo(() => {
        const a = [...selectedIds].sort((x, y) => x - y).join(',');
        const b = [...(vp.assigned_section_ids || [])].sort((x, y) => x - y).join(',');
        return a !== b;
    }, [selectedIds, vp.assigned_section_ids]);

    const liveMetrics = useMemo(() => {
        const activeIds = selectedIds.length > 0 ? selectedIds : sections.map(s => s.id);
        const chosenSections = sections.filter(s => activeIds.includes(s.id));
        const gradesCount = chosenSections.reduce((sum, s) => sum + (s.grades_count || 0), 0);
        const divisionsCount = chosenSections.reduce((sum, s) => sum + (s.divisions_count || 0), 0);
        const teacherSet = new Set();
        chosenSections.forEach(s => (s.teacher_ids || []).forEach(tid => teacherSet.add(tid)));
        return {
            isGeneral: selectedIds.length === 0,
            gradesCount,
            divisionsCount,
            teachersCount: teacherSet.size,
        };
    }, [selectedIds, sections]);

    const toggleSection = (secId) => {
        setSelectedIds(prev =>
            prev.includes(secId) ? prev.filter(id => id !== secId) : [...prev, secId]
        );
    };

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.user.sections', vp.id),
            { section_ids: selectedIds },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="bg-white dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-800 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-5">
            <div>
                <div className="flex items-start justify-between gap-3 mb-4">
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h3 className="text-lg font-black text-slate-900 dark:text-white">{vp.name}</h3>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30">
                                {vp.role_name}
                            </span>
                        </div>
                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{vp.username}</p>
                    </div>
                    <span className={`px-3 py-1 rounded-xl text-xs font-black border ${
                        selectedIds.length > 0 || vp.is_executive_fallback
                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                            : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30'
                    }`}>
                        {selectedIds.length > 0
                            ? `مقيد بـ ${selectedIds.length} مرحلة`
                            : (vp.is_executive_fallback ? 'مدير تنفيذي (وكيل الفرع — شامل)' : 'وكيل عام (الكل)')}
                    </span>
                </div>

                {/* Section Buttons */}
                <div className="space-y-2.5">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-black text-slate-600 dark:text-slate-300">
                            اختر المراحل/الأقسام التي يشرف عليها الوكيل:
                        </span>
                        {selectedIds.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setSelectedIds([])}
                                className="text-[11px] font-bold text-slate-400 hover:text-rose-500 transition-colors"
                            >
                                تفريغ (وكيل عام)
                            </button>
                        )}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {sections.map(sec => {
                            const active = selectedIds.includes(sec.id);
                            return (
                                <button
                                    key={sec.id}
                                    type="button"
                                    onClick={() => toggleSection(sec.id)}
                                    className={`inline-flex items-center gap-1.5 px-3.5 py-2 rounded-2xl text-xs font-black border transition-all ${
                                        active
                                            ? 'bg-primary-600 text-white border-primary-600 shadow-sm shadow-primary-500/25'
                                            : 'bg-slate-50 dark:bg-slate-800/60 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-primary-400'
                                    }`}
                                >
                                    {active ? <Check size={14} /> : <Layers size={13} className="text-slate-400" />}
                                    <span>{sec.name}</span>
                                </button>
                            );
                        })}
                        {sections.length === 0 && (
                            <p className="text-xs text-slate-400 font-semibold">لا توجد مراحل دراسية مسجلة في هذا الفرع.</p>
                        )}
                    </div>
                </div>
            </div>

            {/* Live Counters + Save */}
            <div className="space-y-4 pt-4 border-t border-slate-100 dark:border-slate-800">
                <div className="grid grid-cols-3 gap-2">
                    <div className="bg-slate-50 dark:bg-slate-800/60 rounded-2xl p-2.5 text-center border border-slate-100 dark:border-slate-800">
                        <div className="text-base font-black text-slate-900 dark:text-white font-mono">{liveMetrics.gradesCount}</div>
                        <div className="text-[10px] font-bold text-slate-500">صف دراسي</div>
                    </div>
                    <div className="bg-slate-50 dark:bg-slate-800/60 rounded-2xl p-2.5 text-center border border-slate-100 dark:border-slate-800">
                        <div className="text-base font-black text-slate-900 dark:text-white font-mono">{liveMetrics.divisionsCount}</div>
                        <div className="text-[10px] font-bold text-slate-500">شعبة</div>
                    </div>
                    <div className="bg-primary-50/70 dark:bg-primary-500/10 rounded-2xl p-2.5 text-center border border-primary-100 dark:border-primary-500/20">
                        <div className="text-base font-black text-primary-700 dark:text-primary-300 font-mono">{liveMetrics.teachersCount}</div>
                        <div className="text-[10px] font-bold text-primary-700/80 dark:text-primary-300/80">معلم بالجدول</div>
                    </div>
                </div>

                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`w-full inline-flex items-center justify-center gap-2 py-2.5 px-4 rounded-2xl text-xs font-black transition-all ${
                        isDirty
                            ? 'bg-primary-600 hover:bg-primary-700 text-white shadow-md shadow-primary-500/20'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={15} />
                    {saving ? 'جاري الحفظ...' : isDirty ? 'حفظ نطاق الوكيل' : 'محفوظ ومحدّث'}
                </button>
            </div>
        </div>
    );
}

function AcademicMentorCard({ mentor, subjects }) {
    const [selectedSubIds, setSelectedSubIds] = useState(mentor.assigned_subject_ids || []);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        setSelectedSubIds(mentor.assigned_subject_ids || []);
    }, [mentor.assigned_subject_ids]);

    const isDirty = useMemo(() => {
        const a = [...selectedSubIds].sort((x, y) => x - y).join(',');
        const b = [...(mentor.assigned_subject_ids || [])].sort((x, y) => x - y).join(',');
        return a !== b;
    }, [selectedSubIds, mentor.assigned_subject_ids]);

    const liveTeachersCount = useMemo(() => {
        const set = new Set();
        subjects
            .filter(s => selectedSubIds.includes(s.id))
            .forEach(s => (s.teacher_ids || []).forEach(tid => set.add(tid)));
        return set.size;
    }, [selectedSubIds, subjects]);

    const toggleSubject = (subId) => {
        setSelectedSubIds(prev =>
            prev.includes(subId) ? prev.filter(id => id !== subId) : [...prev, subId]
        );
    };

    const handleSave = () => {
        router.post(
            route('hr.supervision-scopes.user.subjects', mentor.id),
            { subject_ids: selectedSubIds },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="bg-white dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-800 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-5">
            <div>
                <div className="flex items-start justify-between gap-3 mb-4">
                    <div>
                        <div className="flex items-center gap-2 flex-wrap">
                            <h3 className="text-lg font-black text-slate-900 dark:text-white">{mentor.name}</h3>
                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30">
                                {mentor.role_name}
                            </span>
                        </div>
                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{mentor.username}</p>
                    </div>
                    <div className="text-left shrink-0">
                        <span className="inline-flex items-center gap-1 px-3 py-1 rounded-xl text-xs font-black bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/30">
                            <Users size={13} />
                            {liveTeachersCount} معلم
                        </span>
                    </div>
                </div>

                <div className="space-y-2.5">
                    <div className="flex items-center justify-between">
                        <span className="text-xs font-black text-slate-600 dark:text-slate-300">
                            المواد الدراسية المسندة للموجه:
                        </span>
                        <span className="text-[11px] font-bold text-slate-400">
                            {selectedSubIds.length} مادة مختارة
                        </span>
                    </div>
                    <div className="flex flex-wrap gap-2 max-h-52 overflow-y-auto p-1">
                        {subjects.map(sub => {
                            const active = selectedSubIds.includes(sub.id);
                            const uncovered = !sub.is_covered && !active;
                            return (
                                <button
                                    key={sub.id}
                                    type="button"
                                    onClick={() => toggleSubject(sub.id)}
                                    className={`inline-flex items-center gap-1.5 px-3 py-1.5 rounded-2xl text-xs font-bold border transition-all ${
                                        active
                                            ? 'bg-blue-600 text-white border-blue-600 shadow-sm'
                                            : uncovered
                                                ? 'bg-amber-50/80 dark:bg-amber-500/10 text-amber-800 dark:text-amber-300 border-amber-300 dark:border-amber-500/30 hover:border-blue-400'
                                                : 'bg-slate-50 dark:bg-slate-800/60 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:border-blue-400'
                                    }`}
                                >
                                    {active ? <Check size={13} /> : <BookOpen size={12} />}
                                    <span>{sub.name}</span>
                                    <span className={`text-[10px] font-mono px-1.5 rounded-md ${
                                        active ? 'bg-white/20 text-white' : 'bg-slate-200/70 dark:bg-slate-700 text-slate-600 dark:text-slate-300'
                                    }`}>
                                        {(sub.teacher_ids || []).length}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </div>
            </div>

            <div className="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3">
                <p className="text-[11px] font-bold text-slate-500 dark:text-slate-400">
                    يظهر للموجه تلقائياً معلمو هذه المواد في الجدول.
                </p>
                <button
                    type="button"
                    disabled={saving || !isDirty}
                    onClick={handleSave}
                    className={`inline-flex items-center gap-1.5 px-4 py-2 rounded-2xl text-xs font-black transition-all shrink-0 ${
                        isDirty
                            ? 'bg-blue-600 hover:bg-blue-700 text-white shadow-md'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-400 cursor-not-allowed'
                    }`}
                >
                    <Save size={14} />
                    {saving ? 'حفظ...' : isDirty ? 'حفظ المواد' : 'محفوظ'}
                </button>
            </div>
        </div>
    );
}

function AdminSupervisorPickerModal({ supervisor, teachers, sections, onClose }) {
    const [search, setSearch] = useState('');
    const [onlyUncovered, setOnlyUncovered] = useState(false);
    const [sectionFilter, setSectionFilter] = useState('');
    const [selectedTeacherIds, setSelectedTeacherIds] = useState(supervisor?.subordinate_teacher_user_ids || []);
    const [makePrimary, setMakePrimary] = useState(false);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (supervisor) {
            setSelectedTeacherIds(supervisor.subordinate_teacher_user_ids || []);
            setSearch('');
            setOnlyUncovered(false);
            setSectionFilter('');
        }
    }, [supervisor]);

    if (!supervisor) return null;

    const filteredTeachers = teachers.filter(t => {
        if (onlyUncovered && t.has_admin_supervisor && !selectedTeacherIds.includes(t.id)) {
            return false;
        }
        if (sectionFilter && !(t.section_ids || []).includes(Number(sectionFilter))) {
            return false;
        }
        if (search.trim()) {
            const q = search.trim().toLowerCase();
            const hay = `${t.name} ${t.department_name} ${(t.subject_names || []).join(' ')}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });

    const toggleTeacher = (tid) => {
        setSelectedTeacherIds(prev =>
            prev.includes(tid) ? prev.filter(id => id !== tid) : [...prev, tid]
        );
    };

    const selectAllFiltered = () => {
        const merged = new Set(selectedTeacherIds);
        filteredTeachers.forEach(t => merged.add(t.id));
        setSelectedTeacherIds([...merged]);
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        router.post(
            route('hr.supervision-scopes.admin-supervisor.teachers', supervisor.id),
            {
                teacher_user_ids: selectedTeacherIds,
                mode: 'sync_roster',
                make_primary: makePrimary,
            },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onSuccess: () => onClose(),
                onFinish: () => setSaving(false),
            }
        );
    };

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4" dir="rtl">
            <div className="absolute inset-0 bg-slate-900/60 backdrop-blur-sm" onClick={() => !saving && onClose()} />
            <div className="relative bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 w-full max-w-2xl z-10 overflow-hidden flex flex-col max-h-[88vh]">
                <div className="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-900">
                    <div>
                        <h3 className="text-base font-black text-slate-900 dark:text-white">
                            توزيع المعلمين على المشرف: {supervisor.name}
                        </h3>
                        <p className="text-xs font-semibold text-slate-500 mt-0.5">
                            محدد حالياً: {selectedTeacherIds.length} معلم — لن يتم مسح الموجهين الأكاديميين
                        </p>
                    </div>
                    <button type="button" onClick={onClose} disabled={saving} className="p-2 rounded-xl text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">
                        <X size={18} />
                    </button>
                </div>

                <div className="p-4 border-b border-slate-100 dark:border-slate-800 space-y-3 bg-slate-50/40 dark:bg-slate-950/30">
                    <div className="flex flex-wrap items-center gap-2">
                        <div className="relative flex-1 min-w-[200px]">
                            <Search size={15} className="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={e => setSearch(e.target.value)}
                                placeholder="ابحث باسم المعلم أو المادة أو القسم..."
                                className="w-full rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 pr-10 pl-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <select
                            value={sectionFilter}
                            onChange={e => setSectionFilter(e.target.value)}
                            className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs font-bold"
                        >
                            <option value="">كل المراحل</option>
                            {sections.map(s => (
                                <option key={s.id} value={s.id}>{s.name}</option>
                            ))}
                        </select>
                        <button
                            type="button"
                            onClick={() => setOnlyUncovered(v => !v)}
                            className={`px-3 py-2 rounded-2xl text-xs font-black border transition-all ${
                                onlyUncovered
                                    ? 'bg-amber-500 text-white border-amber-500'
                                    : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'
                            }`}
                        >
                            بدون مشرف إداري فقط
                        </button>
                    </div>
                    <div className="flex items-center justify-between text-xs">
                        <button type="button" onClick={selectAllFiltered} className="font-black text-primary-600 hover:underline">
                            تحديد جميع الظاهرين ({filteredTeachers.length})
                        </button>
                        <label className="inline-flex items-center gap-1.5 font-bold text-slate-600 dark:text-slate-300 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={makePrimary}
                                onChange={e => setMakePrimary(e.target.checked)}
                                className="rounded text-primary-600"
                            />
                            تعيين هذا المشرف كمدير مباشر أساسي للإجازات
                        </label>
                    </div>
                </div>

                <form onSubmit={handleSubmit} className="flex-1 flex flex-col overflow-hidden">
                    <div className="flex-1 overflow-y-auto p-4 space-y-2">
                        {filteredTeachers.map(t => {
                            const checked = selectedTeacherIds.includes(t.id);
                            return (
                                <label
                                    key={t.id}
                                    className={`flex items-center justify-between gap-3 p-3 rounded-2xl border cursor-pointer transition-all ${
                                        checked
                                            ? 'bg-primary-50/70 dark:bg-primary-500/10 border-primary-300 dark:border-primary-500/40'
                                            : 'bg-white dark:bg-slate-900 border-slate-200/80 dark:border-slate-800 hover:border-slate-300'
                                    }`}
                                >
                                    <div className="flex items-center gap-3 min-w-0">
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={() => toggleTeacher(t.id)}
                                            className="rounded text-primary-600 w-4 h-4 shrink-0"
                                        />
                                        <div className="min-w-0">
                                            <div className="text-sm font-black text-slate-900 dark:text-white truncate">{t.name}</div>
                                            <div className="text-[11px] font-semibold text-slate-500 truncate">
                                                {(t.subject_names || []).length > 0 ? t.subject_names.join('، ') : t.department_name}
                                            </div>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1.5 flex-wrap justify-end shrink-0">
                                        {!t.has_admin_supervisor && (
                                            <span className="px-2 py-0.5 rounded-lg text-[10px] font-black bg-amber-50 text-amber-700 border border-amber-200">
                                                بلا مشرف إداري
                                            </span>
                                        )}
                                        {(t.managers || []).slice(0, 2).map(m => (
                                            <span key={m.employee_id} className="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                                                {m.name}
                                            </span>
                                        ))}
                                    </div>
                                </label>
                            );
                        })}
                        {filteredTeachers.length === 0 && (
                            <p className="text-center py-8 text-xs font-bold text-slate-400">لا يوجد معلمون مطابقون للبحث.</p>
                        )}
                    </div>

                    <div className="p-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2 bg-slate-50/70 dark:bg-slate-900">
                        <button type="button" onClick={onClose} disabled={saving} className="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-100">
                            إلغاء
                        </button>
                        <button type="submit" disabled={saving} className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-black bg-primary-600 hover:bg-primary-700 text-white shadow-md">
                            <Save size={14} />
                            {saving ? 'جاري الحفظ...' : `حفظ القائمة (${selectedTeacherIds.length} معلم)`}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

export default function SupervisionScopesIndex({
    tablesReady = true,
    isSystemAdmin = false,
    branches = [],
    selectedBranchId = null,
    sections = [],
    subjects = [],
    vicePrincipals = [],
    hasExecutiveFallbackVp = false,
    headsOfGuidance = [],
    academicMentors = [],
    generalSupervisors = [],
    adminSupervisors = [],
    teachers = [],
    readiness = {},
}) {
    const { flash } = usePage().props;
    const [activeTab, setActiveTab] = useState('vp'); // 'vp' | 'guidance' | 'admin_sup'
    const [pickerSupervisor, setPickerSupervisor] = useState(null);

    // Admin Supervisor Tab — Teachers table state
    const [teacherSearch, setTeacherSearch] = useState('');
    const [coverageFilter, setCoverageFilter] = useState('all'); // 'all' | 'uncovered' | 'covered'
    const [teacherSectionFilter, setTeacherSectionFilter] = useState('');
    const [selectedTeacherIds, setSelectedTeacherIds] = useState([]);
    const [bulkSupervisorId, setBulkSupervisorId] = useState(adminSupervisors?.[0]?.id ? String(adminSupervisors[0].id) : '');
    const [bulkAssigning, setBulkAssigning] = useState(false);

    useEffect(() => {
        if (!bulkSupervisorId && adminSupervisors?.length > 0) {
            setBulkSupervisorId(String(adminSupervisors[0].id));
        }
    }, [adminSupervisors, bulkSupervisorId]);

    const uncoveredSubjects = useMemo(() => subjects.filter(s => !s.is_covered), [subjects]);
    const teachersWithoutAdminSup = useMemo(() => teachers.filter(t => !t.has_admin_supervisor), [teachers]);

    const filteredTeachers = useMemo(() => {
        return teachers.filter(t => {
            if (coverageFilter === 'uncovered' && t.has_admin_supervisor) return false;
            if (coverageFilter === 'covered' && !t.has_admin_supervisor) return false;
            if (teacherSectionFilter && !(t.section_ids || []).includes(Number(teacherSectionFilter))) return false;
            if (teacherSearch.trim()) {
                const q = teacherSearch.trim().toLowerCase();
                const hay = `${t.name} ${t.department_name} ${(t.subject_names || []).join(' ')} ${(t.managers || []).map(m => m.name).join(' ')}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }, [teachers, coverageFilter, teacherSectionFilter, teacherSearch]);

    const teachersById = useMemo(() => {
        const map = {};
        teachers.forEach(t => { map[t.id] = t; });
        return map;
    }, [teachers]);

    const handleBranchChange = (branchId) => {
        router.get(route('hr.supervision-scopes'), { branch_id: branchId || undefined }, { preserveState: false });
    };

    const handleDetachTeacherFromSup = (supUserId, teacherUserId) => {
        router.post(
            route('hr.supervision-scopes.admin-supervisor.teachers', supUserId),
            { teacher_user_ids: [teacherUserId], mode: 'detach' },
            { preserveScroll: true }
        );
    };

    const handleBulkAssignToSupervisor = () => {
        if (!bulkSupervisorId || selectedTeacherIds.length === 0) return;
        router.post(
            route('hr.supervision-scopes.admin-supervisor.teachers', bulkSupervisorId),
            { teacher_user_ids: selectedTeacherIds, mode: 'append' },
            {
                preserveScroll: true,
                onStart: () => setBulkAssigning(true),
                onSuccess: () => setSelectedTeacherIds([]),
                onFinish: () => setBulkAssigning(false),
            }
        );
    };

    const overallPct = readiness?.overall_pct ?? 100;

    return (
        <AdminLayout activeMenu="توزيع الإشراف والنطاقات">
            <Head title="مركز توزيع الإشراف والنطاقات | النظام الإداري" />

            <div className="max-w-7xl mx-auto space-y-6 pb-12" dir="rtl">
                {flash?.success && (
                    <div className="bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 text-emerald-800 dark:text-emerald-200 px-5 py-3.5 rounded-2xl text-sm font-bold flex items-center gap-2">
                        <CheckCircle2 size={18} className="shrink-0" />
                        <span>{flash.success}</span>
                    </div>
                )}
                {flash?.error && (
                    <div className="bg-rose-50 dark:bg-rose-500/10 border border-rose-200 dark:border-rose-500/30 text-rose-800 dark:text-rose-200 px-5 py-3.5 rounded-2xl text-sm font-bold flex items-center gap-2">
                        <AlertTriangle size={18} className="shrink-0" />
                        <span>{flash.error}</span>
                    </div>
                )}

                {!tablesReady && (
                    <div className="bg-amber-50 dark:bg-amber-500/10 border border-amber-300 dark:border-amber-500/30 text-amber-900 dark:text-amber-200 px-5 py-4 rounded-2xl text-sm font-bold flex items-center gap-3">
                        <AlertTriangle size={20} className="shrink-0 text-amber-600" />
                        <span>يرجى تشغيل أمر الهجرة <code className="px-2 py-0.5 rounded bg-amber-100 dark:bg-amber-900/40 font-mono">php artisan migrate</code> لتفعيل حفظ جداول المراحل والمواد.</span>
                    </div>
                )}

                {/* Hero Header + Readiness Gauge */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-[2rem] p-6 md:p-8 shadow-sm space-y-6">
                    <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div>
                            <div className="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 text-xs font-black mb-2 border border-primary-200/70 dark:border-primary-500/30">
                                <ShieldCheck size={14} /> إدارة التغطية والنطاقات في الفرع
                            </div>
                            <h1 className="text-2xl md:text-3xl font-black text-slate-900 dark:text-white">
                                مركز توزيع الإشراف والنطاقات
                            </h1>
                            <p className="text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                تحكم فوري بتوزيع الوكلاء على الأقسام، والموجهين على المواد، والمعلمين على المشرفين الإداريين في مكان واحد.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            {isSystemAdmin && branches.length > 0 && (
                                <select
                                    value={selectedBranchId || ''}
                                    onChange={e => handleBranchChange(e.target.value)}
                                    className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-4 py-2.5 text-xs font-black"
                                >
                                    {branches.map(b => (
                                        <option key={b.id} value={b.id}>{b.name}</option>
                                    ))}
                                </select>
                            )}
                            <Link
                                href={route('hr.employees')}
                                className="inline-flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-black transition-colors"
                            >
                                <Users size={15} /> دليل الموظفين
                            </Link>
                        </div>
                    </div>

                    {/* Readiness Bar */}
                    <div className="p-5 rounded-3xl bg-slate-50/90 dark:bg-slate-950/60 border border-slate-200/70 dark:border-slate-800 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex items-center gap-2.5">
                                <Sparkles size={18} className="text-primary-600" />
                                <span className="text-sm font-black text-slate-900 dark:text-white">جاهزية التغطية الإشرافية للفرع</span>
                            </div>
                            <span className={`px-3.5 py-1 rounded-full text-sm font-black font-mono border ${
                                overallPct >= 90
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300'
                                    : overallPct >= 50
                                        ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300'
                                        : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300'
                            }`}>
                                {overallPct}%
                            </span>
                        </div>

                        <div className="w-full h-3 rounded-full bg-slate-200 dark:bg-slate-800 overflow-hidden">
                            <div
                                className={`h-full rounded-full transition-all duration-700 ${
                                    overallPct >= 90 ? 'bg-emerald-500' : overallPct >= 50 ? 'bg-amber-500' : 'bg-rose-500'
                                }`}
                                style={{ width: `${Math.max(overallPct, 3)}%` }}
                            />
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <button type="button" onClick={() => setActiveTab('vp')} className="text-right p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-primary-300 transition-all">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-black text-slate-600 dark:text-slate-300">1. تغطية الأقسام للوكلاء</span>
                                    <span className="text-xs font-black font-mono text-indigo-600">{readiness.sections_covered ?? 0}/{readiness.sections_total ?? 0}</span>
                                </div>
                                <div className="text-[11px] font-semibold text-slate-400 mt-1">
                                    وكيلا الأساسي والثانوية ({readiness.sections_pct ?? 100}%)
                                </div>
                            </button>

                            <button type="button" onClick={() => setActiveTab('guidance')} className="text-right p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-primary-300 transition-all">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-black text-slate-600 dark:text-slate-300">2. تغطية المواد بالموجهين</span>
                                    <span className="text-xs font-black font-mono text-blue-600">{readiness.subjects_covered ?? 0}/{readiness.subjects_total ?? 0}</span>
                                </div>
                                <div className="text-[11px] font-semibold text-slate-400 mt-1">
                                    {uncoveredSubjects.length > 0 ? `${uncoveredSubjects.length} مادة بانتظار إسناد موجه` : 'جميع المواد مغطاة بالكامل'}
                                </div>
                            </button>

                            <button type="button" onClick={() => setActiveTab('admin_sup')} className="text-right p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-primary-300 transition-all">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-black text-slate-600 dark:text-slate-300">3. تغطية المعلمين بمشرف إداري</span>
                                    <span className="text-xs font-black font-mono text-emerald-600">{readiness.teachers_covered ?? 0}/{readiness.teachers_total ?? 0}</span>
                                </div>
                                <div className="text-[11px] font-semibold text-slate-400 mt-1">
                                    {teachersWithoutAdminSup.length > 0 ? `${teachersWithoutAdminSup.length} معلم بدون مشرف إداري مباشر` : 'جميع المعلمين مغطّون'}
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                {/* 3 Interactive Tabs */}
                <div className="flex flex-wrap gap-2 bg-white dark:bg-slate-900 p-2 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm">
                    <button
                        type="button"
                        onClick={() => setActiveTab('vp')}
                        className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-black transition-all ${
                            activeTab === 'vp'
                                ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20'
                                : 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'
                        }`}
                    >
                        <Layers size={17} />
                        <span>وكالة الأقسام (الأساسي / الثانوية)</span>
                        <span className={`px-2 py-0.5 rounded-full text-[11px] font-mono ${activeTab === 'vp' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800'}`}>
                            {vicePrincipals.length}
                        </span>
                    </button>

                    <button
                        type="button"
                        onClick={() => setActiveTab('guidance')}
                        className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-black transition-all ${
                            activeTab === 'guidance'
                                ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20'
                                : 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'
                        }`}
                    >
                        <BookOpen size={17} />
                        <span>التوجيه الأكاديمي (الموجهون والمواد)</span>
                        {uncoveredSubjects.length > 0 && (
                            <span className="px-2 py-0.5 rounded-full text-[11px] font-black bg-amber-400 text-slate-900">
                                {uncoveredSubjects.length} غير مغطاة
                            </span>
                        )}
                    </button>

                    <button
                        type="button"
                        onClick={() => setActiveTab('admin_sup')}
                        className={`flex items-center gap-2 px-5 py-3 rounded-2xl text-sm font-black transition-all ${
                            activeTab === 'admin_sup'
                                ? 'bg-primary-600 text-white shadow-md shadow-primary-500/20'
                                : 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'
                        }`}
                    >
                        <UserCheck size={17} />
                        <span>الإشراف الإداري والمعلمون</span>
                        {teachersWithoutAdminSup.length > 0 && (
                            <span className="px-2 py-0.5 rounded-full text-[11px] font-black bg-amber-400 text-slate-900">
                                {teachersWithoutAdminSup.length} بدون مشرف
                            </span>
                        )}
                    </button>
                </div>

                {/* Tab 1: Vice Principals */}
                {activeTab === 'vp' && (
                    <div className="space-y-4">
                        {hasExecutiveFallbackVp && (
                            <div className="bg-emerald-50/90 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 rounded-3xl p-4 flex items-center gap-3 text-emerald-800 dark:text-emerald-200 text-xs sm:text-sm font-bold">
                                <ShieldCheck size={20} className="shrink-0 text-emerald-600 dark:text-emerald-400" />
                                <span>لا يوجد وكيل مستقل في هذا الفرع — يتولى المدير التنفيذي مهام الوكيل بنطاق شامل على مستوى الفرع بالكامل.</span>
                            </div>
                        )}
                        {vicePrincipals.length > 0 ? (
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                {vicePrincipals.map(vp => (
                                    <VicePrincipalCard key={vp.id} vp={vp} sections={sections} />
                                ))}
                            </div>
                        ) : (
                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-10 text-center space-y-2">
                                <Layers size={36} className="mx-auto text-slate-300" />
                                <h3 className="text-base font-black text-slate-800 dark:text-white">لا يوجد حسابات بدور «وكيل» في هذا الفرع</h3>
                                <p className="text-xs font-semibold text-slate-500">يمكنك إضافة وكيل الأساسي ووكيل الثانوية من دليل الموظفين أو تعديل أدوارهم لتظهر بطاقاتهم هنا تلقائياً.</p>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab 2: Academic Guidance */}
                {activeTab === 'guidance' && (
                    <div className="space-y-6">
                        {headsOfGuidance.length > 0 && (
                            <div className="bg-gradient-to-l from-indigo-50 via-white to-white dark:from-indigo-500/10 dark:via-slate-900 dark:to-slate-900 border border-indigo-200/80 dark:border-indigo-500/30 rounded-3xl p-5 flex flex-wrap items-center justify-between gap-4">
                                <div className="flex items-center gap-3">
                                    <div className="w-11 h-11 rounded-2xl bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 flex items-center justify-center">
                                        <GraduationCap size={22} />
                                    </div>
                                    <div>
                                        <h3 className="text-sm font-black text-slate-900 dark:text-white">
                                            رئيس قسم التوجيه (نطاق شامل لكل المواد والمعلمين بالفرع)
                                        </h3>
                                        <p className="text-xs font-semibold text-slate-500 mt-0.5">
                                            {headsOfGuidance.map(h => h.name).join(' • ')}
                                        </p>
                                    </div>
                                </div>
                                <span className="px-3 py-1 rounded-xl text-xs font-black bg-indigo-600 text-white">صلاحية اعتماد شاملة</span>
                            </div>
                        )}

                        {uncoveredSubjects.length > 0 && (
                            <div className="bg-amber-50/90 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 rounded-3xl p-5 space-y-2.5">
                                <div className="flex items-center gap-2 text-amber-800 dark:text-amber-300 text-sm font-black">
                                    <AlertTriangle size={18} />
                                    <span>مواد دراسية غير مغطاة بموجه حتى الآن ({uncoveredSubjects.length})</span>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    {uncoveredSubjects.map(sub => (
                                        <span key={sub.id} className="px-3 py-1 rounded-xl bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-500/40 text-xs font-bold text-amber-900 dark:text-amber-200">
                                            {sub.name} ({(sub.teacher_ids || []).length} معلم)
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}

                        {academicMentors.length > 0 ? (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                {academicMentors.map(m => (
                                    <AcademicMentorCard key={m.id} mentor={m} subjects={subjects} />
                                ))}
                            </div>
                        ) : (
                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-10 text-center space-y-2">
                                <BookOpen size={36} className="mx-auto text-slate-300" />
                                <h3 className="text-base font-black text-slate-800 dark:text-white">لا يوجد موجهون مسجلون في هذا الفرع</h3>
                                <p className="text-xs font-semibold text-slate-500">أضف موظفاً بدور «موجه» ليظهر هنا وتتمكن من إسناد مواده الدراسية بضغطة زر.</p>
                            </div>
                        )}
                    </div>
                )}

                {/* Tab 3: Administrative Supervision */}
                {activeTab === 'admin_sup' && (
                    <div className="space-y-6">
                        {generalSupervisors.length > 0 && (
                            <div className="bg-gradient-to-l from-emerald-50 via-white to-white dark:from-emerald-500/10 dark:via-slate-900 dark:to-slate-900 border border-emerald-200/80 dark:border-emerald-500/30 rounded-3xl p-5 flex flex-wrap items-center justify-between gap-4">
                                <div className="flex items-center gap-3">
                                    <div className="w-11 h-11 rounded-2xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 flex items-center justify-center">
                                        <ShieldCheck size={22} />
                                    </div>
                                    <div>
                                        <h3 className="text-sm font-black text-slate-900 dark:text-white">
                                            المشرف العام (صلاحية شاملة على كافة مراحل ومعلمي الفرع)
                                        </h3>
                                        <p className="text-xs font-semibold text-slate-500 mt-0.5">
                                            {generalSupervisors.map(g => g.name).join(' • ')}
                                        </p>
                                    </div>
                                </div>
                                <span className="px-3 py-1 rounded-xl text-xs font-black bg-emerald-600 text-white">إشراف إداري شامل</span>
                            </div>
                        )}

                        {/* Admin Supervisors Cards */}
                        {adminSupervisors.length > 0 ? (
                            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                                {adminSupervisors.map(sup => {
                                    const subTeachers = (sup.subordinate_teacher_user_ids || [])
                                        .map(tid => teachersById[tid])
                                        .filter(Boolean);
                                    return (
                                        <div key={sup.id} className="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-3xl p-6 shadow-sm flex flex-col justify-between gap-4">
                                            <div>
                                                <div className="flex items-start justify-between gap-3 mb-4">
                                                    <div>
                                                        <div className="flex items-center gap-2">
                                                            <h3 className="text-lg font-black text-slate-900 dark:text-white">{sup.name}</h3>
                                                            <span className="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-teal-50 text-teal-700 border border-teal-200 dark:bg-teal-500/15 dark:text-teal-300">
                                                                {sup.role_name}
                                                            </span>
                                                        </div>
                                                        <p className="text-xs font-mono text-slate-400 mt-0.5">@{sup.username}</p>
                                                    </div>
                                                    <span className="px-3 py-1 rounded-xl text-xs font-black bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-mono">
                                                        {subTeachers.length} معلم مباشر
                                                    </span>
                                                </div>

                                                <div className="flex flex-wrap gap-1.5 min-h-[44px] max-h-40 overflow-y-auto">
                                                    {subTeachers.map(t => (
                                                        <span key={t.id} className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-xs font-bold bg-primary-50 dark:bg-primary-500/10 text-primary-800 dark:text-primary-200 border border-primary-200/70 dark:border-primary-500/30">
                                                            <span>{t.name}</span>
                                                            <button
                                                                type="button"
                                                                onClick={() => handleDetachTeacherFromSup(sup.id, t.id)}
                                                                className="text-primary-500 hover:text-rose-600 transition-colors"
                                                                title="إزالة هذا المعلم من المشرف فقط"
                                                            >
                                                                <X size={13} />
                                                            </button>
                                                        </span>
                                                    ))}
                                                    {subTeachers.length === 0 && (
                                                        <p className="text-xs font-semibold text-amber-600">لم يُسند لهذا المشرف معلمون مباشرون بعد.</p>
                                                    )}
                                                </div>
                                            </div>

                                            <div className="pt-4 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                                                <button
                                                    type="button"
                                                    onClick={() => setPickerSupervisor(sup)}
                                                    className="inline-flex items-center gap-2 px-4 py-2 rounded-2xl text-xs font-black bg-primary-600 hover:bg-primary-700 text-white shadow-sm"
                                                >
                                                    <UserPlus size={14} /> اختيار وإدارة معلمي المشرف
                                                </button>
                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                    {sections.map(sec => {
                                                        const active = (sup.assigned_section_ids || []).includes(sec.id);
                                                        return (
                                                            <button
                                                                key={sec.id}
                                                                type="button"
                                                                onClick={() => {
                                                                    const next = active
                                                                        ? (sup.assigned_section_ids || []).filter(id => id !== sec.id)
                                                                        : [...(sup.assigned_section_ids || []), sec.id];
                                                                    router.post(route('hr.supervision-scopes.user.sections', sup.id), { section_ids: next }, { preserveScroll: true });
                                                                }}
                                                                className={`px-2.5 py-1 rounded-xl text-[11px] font-bold border transition-all ${
                                                                    active
                                                                        ? 'bg-slate-800 text-white border-slate-800 dark:bg-white dark:text-slate-900'
                                                                        : 'bg-slate-50 dark:bg-slate-800 text-slate-500 border-slate-200 dark:border-slate-700'
                                                                }`}
                                                                title="ربط سريع بمرحلة كاملة (اختياري)"
                                                            >
                                                                {sec.name}
                                                            </button>
                                                        );
                                                    })}
                                                </div>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        ) : (
                            <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-8 text-center">
                                <p className="text-sm font-bold text-slate-500">لا يوجد حسابات بدور «مشرف إداري» في هذا الفرع بعد.</p>
                            </div>
                        )}

                        {/* Branch Teachers Coverage Audit & Quick Bulk Assignment */}
                        <div className="bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-3xl overflow-hidden shadow-sm">
                            <div className="p-5 border-b border-slate-100 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                                <div>
                                    <h3 className="text-base font-black text-slate-900 dark:text-white">
                                        سجل تغطية المعلمين وتوزيعهم الجماعي
                                    </h3>
                                    <p className="text-xs font-semibold text-slate-500 mt-0.5">
                                        تأكد من عدم وجود معلم بدون مشرف إداري — الإسناد من هنا يحفظ موجهي المواد تلقائياً.
                                    </p>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    <div className="relative">
                                        <Search size={15} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                        <input
                                            type="text"
                                            value={teacherSearch}
                                            onChange={e => setTeacherSearch(e.target.value)}
                                            placeholder="بحث عن معلم أو مادة..."
                                            className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 pr-9 pl-3 py-2 text-xs font-bold"
                                        />
                                    </div>
                                    <select
                                        value={teacherSectionFilter}
                                        onChange={e => setTeacherSectionFilter(e.target.value)}
                                        className="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2 text-xs font-bold"
                                    >
                                        <option value="">كل المراحل</option>
                                        {sections.map(s => (
                                            <option key={s.id} value={s.id}>{s.name}</option>
                                        ))}
                                    </select>
                                    <div className="flex bg-slate-100 dark:bg-slate-800 p-1 rounded-2xl">
                                        {[
                                            { id: 'all', label: `الكل (${teachers.length})` },
                                            { id: 'uncovered', label: `بدون مشرف إداري (${teachersWithoutAdminSup.length})` },
                                            { id: 'covered', label: 'مغطى' },
                                        ].map(btn => (
                                            <button
                                                key={btn.id}
                                                type="button"
                                                onClick={() => setCoverageFilter(btn.id)}
                                                className={`px-3 py-1.5 rounded-xl text-xs font-black transition-all ${
                                                    coverageFilter === btn.id
                                                        ? 'bg-white dark:bg-slate-900 text-primary-600 shadow-sm'
                                                        : 'text-slate-500'
                                                }`}
                                            >
                                                {btn.label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            </div>

                            {selectedTeacherIds.length > 0 && adminSupervisors.length > 0 && (
                                <div className="px-5 py-3 bg-primary-50/80 dark:bg-primary-500/10 border-b border-primary-200/70 dark:border-primary-500/30 flex flex-wrap items-center justify-between gap-3">
                                    <span className="text-xs font-black text-primary-800 dark:text-primary-200">
                                        تم تحديد {selectedTeacherIds.length} معلم
                                    </span>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <select
                                            value={bulkSupervisorId}
                                            onChange={e => setBulkSupervisorId(e.target.value)}
                                            className="rounded-xl border border-primary-200 dark:border-primary-700 bg-white dark:bg-slate-900 px-3 py-1.5 text-xs font-bold"
                                        >
                                            {adminSupervisors.map(s => (
                                                <option key={s.id} value={s.id}>{s.name}</option>
                                            ))}
                                        </select>
                                        <button
                                            type="button"
                                            disabled={bulkAssigning || !bulkSupervisorId}
                                            onClick={handleBulkAssignToSupervisor}
                                            className="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-xl text-xs font-black bg-primary-600 hover:bg-primary-700 text-white"
                                        >
                                            <UserPlus size={14} />
                                            {bulkAssigning ? 'جاري الإسناد...' : 'إسناد للمشرف المحدد'}
                                        </button>
                                        <button type="button" onClick={() => setSelectedTeacherIds([])} className="text-xs font-bold text-slate-500 hover:text-rose-500 px-2">
                                            إلغاء
                                        </button>
                                    </div>
                                </div>
                            )}

                            <div className="overflow-x-auto">
                                <table className="w-full text-right text-xs">
                                    <thead className="bg-slate-50 dark:bg-slate-950/50 border-b border-slate-100 dark:border-slate-800 text-slate-500 font-black">
                                        <tr>
                                            <th className="p-3.5 w-10">
                                                <input
                                                    type="checkbox"
                                                    checked={filteredTeachers.length > 0 && filteredTeachers.every(t => selectedTeacherIds.includes(t.id))}
                                                    onChange={e => {
                                                        if (e.target.checked) {
                                                            setSelectedTeacherIds(filteredTeachers.map(t => t.id));
                                                        } else {
                                                            setSelectedTeacherIds([]);
                                                        }
                                                    }}
                                                    className="rounded text-primary-600"
                                                />
                                            </th>
                                            <th className="p-3.5">المعلم</th>
                                            <th className="p-3.5">المراحل والمواد</th>
                                            <th className="p-3.5">المشرفون والمدراء المباشرون</th>
                                            <th className="p-3.5">حالة التغطية</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                        {filteredTeachers.map(t => (
                                            <tr key={t.id} className="hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                                                <td className="p-3.5">
                                                    <input
                                                        type="checkbox"
                                                        checked={selectedTeacherIds.includes(t.id)}
                                                        onChange={() => {
                                                            setSelectedTeacherIds(prev =>
                                                                prev.includes(t.id) ? prev.filter(id => id !== t.id) : [...prev, t.id]
                                                            );
                                                        }}
                                                        className="rounded text-primary-600"
                                                    />
                                                </td>
                                                <td className="p-3.5">
                                                    <div className="font-black text-slate-900 dark:text-white">{t.name}</div>
                                                    <div className="text-[11px] text-slate-400">{t.department_name}</div>
                                                </td>
                                                <td className="p-3.5">
                                                    <div className="flex flex-wrap gap-1">
                                                        {(t.section_names || []).map((sn, i) => (
                                                            <span key={i} className="px-2 py-0.5 rounded-lg bg-indigo-50 dark:bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 text-[10px] font-bold">
                                                                {sn}
                                                            </span>
                                                        ))}
                                                        {(t.subject_names || []).slice(0, 3).map((subn, i) => (
                                                            <span key={i} className="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px] font-bold">
                                                                {subn}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </td>
                                                <td className="p-3.5">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        {(t.managers || []).map(m => (
                                                            <span
                                                                key={m.employee_id}
                                                                className={`inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[11px] font-bold border ${
                                                                    m.is_admin_supervisor
                                                                        ? 'bg-teal-50 text-teal-800 border-teal-200 dark:bg-teal-500/15 dark:text-teal-300'
                                                                        : 'bg-slate-50 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300'
                                                                }`}
                                                            >
                                                                {m.is_primary && <Star size={10} className="fill-amber-500 text-amber-500" />}
                                                                <span>{m.name}</span>
                                                                <span className="text-[10px] opacity-70">({m.role_name})</span>
                                                            </span>
                                                        ))}
                                                        {(t.managers || []).length === 0 && (
                                                            <span className="text-slate-400 font-semibold">— لا يوجد إسناد مباشر —</span>
                                                        )}
                                                    </div>
                                                </td>
                                                <td className="p-3.5">
                                                    {t.has_admin_supervisor ? (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-black">
                                                            <CheckCircle2 size={12} /> مشرف مباشر
                                                        </span>
                                                    ) : t.covered_via_section ? (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-blue-50 text-blue-700 border border-blue-200 text-[11px] font-black">
                                                            <Layers size={12} /> مغطى بالمرحلة
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-amber-50 text-amber-700 border border-amber-200 text-[11px] font-black">
                                                            <AlertTriangle size={12} /> بدون مشرف إداري
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                        {filteredTeachers.length === 0 && (
                                            <tr>
                                                <td colSpan="5" className="p-8 text-center text-slate-400 font-bold">
                                                    لا يوجد معلمون مطابقون لعوامل التصفية الحالية.
                                                </td>
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}

                <AdminSupervisorPickerModal
                    supervisor={pickerSupervisor}
                    teachers={teachers}
                    sections={sections}
                    onClose={() => setPickerSupervisor(null)}
                />
            </div>
        </AdminLayout>
    );
}
