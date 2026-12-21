import React, { useState, useMemo } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link } from '@inertiajs/react';
import {
    BookOpen, Calendar, ChevronLeft, Users, AlertCircle, Layers,
    Search, Building2, RotateCcw
} from 'lucide-react';
import SelectInput from '@/Components/SelectInput';

export default function MonthlyGradesIndex({ periods = [], divisions = [], assignedSubjects = {}, isAdmin, isTeacher }) {
    const [selectedPeriod, setSelectedPeriod] = useState(periods[0]?.id || '');
    const [selectedBranchId, setSelectedBranchId] = useState('');
    const [selectedGradeId, setSelectedGradeId] = useState('');
    const [selectedDivisionId, setSelectedDivisionId] = useState('');
    const [searchQuery, setSearchQuery] = useState('');

    // Extract unique branches (for system admin / chairman all-branches view)
    const branches = useMemo(() => {
        const map = {};
        divisions.forEach((div) => {
            if (div.branch) map[div.branch.id] = div.branch;
        });
        return Object.values(map);
    }, [divisions]);

    // Filter divisions by branch first
    const branchFilteredDivisions = useMemo(() => {
        if (!selectedBranchId) return divisions;
        return divisions.filter((div) => String(div.branch_id) === String(selectedBranchId));
    }, [divisions, selectedBranchId]);

    // Extract unique grades from branch-filtered divisions
    const grades = useMemo(() => {
        const map = {};
        branchFilteredDivisions.forEach((div) => {
            if (div.grade) map[div.grade.id] = div.grade;
        });
        return Object.values(map);
    }, [branchFilteredDivisions]);

    // Division options filtered by selected grade (if chosen)
    const divisionOptions = useMemo(() => {
        const source = selectedGradeId
            ? branchFilteredDivisions.filter((d) => String(d.grade_id) === String(selectedGradeId))
            : branchFilteredDivisions;
        return source.map((d) => ({
            value: d.id,
            label: `${d.grade?.name || ''} - ${d.name}`.trim(),
        }));
    }, [branchFilteredDivisions, selectedGradeId]);

    // Final filtered divisions + matching subjects
    const filteredEntries = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return branchFilteredDivisions
            .filter((div) => {
                if (selectedGradeId && String(div.grade_id) !== String(selectedGradeId)) return false;
                if (selectedDivisionId && String(div.id) !== String(selectedDivisionId)) return false;
                return true;
            })
            .map((div) => {
                const rawSubjects = assignedSubjects[div.id] || [];
                const subjects = q
                    ? rawSubjects.filter(
                          (a) =>
                              (a.subject?.name || '').toLowerCase().includes(q) ||
                              (div.name || '').toLowerCase().includes(q) ||
                              (div.grade?.name || '').toLowerCase().includes(q)
                      )
                    : rawSubjects;
                return { division: div, subjects, totalSubjects: rawSubjects.length };
            })
            .filter((entry) => (!q ? true : entry.subjects.length > 0));
    }, [branchFilteredDivisions, selectedGradeId, selectedDivisionId, searchQuery, assignedSubjects]);

    const totalSubjectsCount = filteredEntries.reduce((sum, e) => sum + e.subjects.length, 0);
    const hasActiveFilters = Boolean(selectedBranchId || selectedGradeId || selectedDivisionId || searchQuery.trim());

    const resetFilters = () => {
        setSelectedBranchId('');
        setSelectedGradeId('');
        setSelectedDivisionId('');
        setSearchQuery('');
    };

    return (
        <AdminLayout activeMenu="سجل الدرجات">
            <Head title="رصد الدرجات الشهرية" />

            <div className="space-y-6 animate-fade-in">
                {/* Unified Header */}
                <div className="erp-page-header">
                    <div className="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <div className="erp-page-header-icon">
                                <BookOpen size={24} strokeWidth={1.8} />
                            </div>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                                        سجل درجات الطلاب
                                    </h1>
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/25 tabular-nums">
                                        {filteredEntries.length} شعبة • {totalSubjectsCount} مادة
                                    </span>
                                </div>
                                <p className="text-xs sm:text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                    حدد فترة الرصد والصف أو الشعبة لاستعراض المواد المتاحة وإدخال الدرجات الشهرية
                                </p>
                            </div>
                        </div>

                        {hasActiveFilters && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="erp-btn erp-btn-secondary shrink-0"
                            >
                                <RotateCcw size={15} />
                                <span>إعادة ضبط الفلاتر</span>
                            </button>
                        )}
                    </div>
                </div>

                {/* Filters Card */}
                <div className="erp-card p-5 space-y-4">
                    <div className={`grid grid-cols-1 md:grid-cols-2 ${branches.length > 1 ? 'xl:grid-cols-5' : 'xl:grid-cols-4'} gap-4`}>
                        <div>
                            <label className="erp-label flex items-center gap-1.5">
                                <Calendar className="w-3.5 h-3.5 text-primary-600" />
                                فترة الرصد
                            </label>
                            <SelectInput
                                value={selectedPeriod}
                                onChange={(val) => setSelectedPeriod(val)}
                                className="w-full text-sm font-semibold"
                                placeholder="اختر فترة الرصد"
                                options={periods.map((period) => ({
                                    value: period.id,
                                    label: `${period.month_name} (${String(period.fill_start_date).split('T')[0]} - ${String(period.fill_end_date).split('T')[0]})`,
                                }))}
                            />
                        </div>

                        {branches.length > 1 && (
                            <div>
                                <label className="erp-label flex items-center gap-1.5">
                                    <Building2 className="w-3.5 h-3.5 text-primary-600" />
                                    الفرع
                                </label>
                                <SelectInput
                                    value={selectedBranchId}
                                    onChange={(val) => {
                                        setSelectedBranchId(val);
                                        setSelectedGradeId('');
                                        setSelectedDivisionId('');
                                    }}
                                    className="w-full text-sm font-semibold"
                                    placeholder="جميع الفروع"
                                    isClearable
                                    options={branches.map((b) => ({ value: b.id, label: b.name }))}
                                />
                            </div>
                        )}

                        <div>
                            <label className="erp-label flex items-center gap-1.5">
                                <Layers className="w-3.5 h-3.5 text-primary-600" />
                                الصف الدراسي
                            </label>
                            <SelectInput
                                value={selectedGradeId}
                                onChange={(val) => {
                                    setSelectedGradeId(val);
                                    setSelectedDivisionId('');
                                }}
                                className="w-full text-sm font-semibold"
                                placeholder="جميع الصفوف"
                                isClearable
                                options={grades.map((grade) => ({ value: grade.id, label: grade.name }))}
                            />
                        </div>

                        <div>
                            <label className="erp-label flex items-center gap-1.5">
                                <Users className="w-3.5 h-3.5 text-primary-600" />
                                الشعبة
                            </label>
                            <SelectInput
                                value={selectedDivisionId}
                                onChange={(val) => setSelectedDivisionId(val)}
                                className="w-full text-sm font-semibold"
                                placeholder="جميع الشعب"
                                isClearable
                                options={divisionOptions}
                            />
                        </div>

                        <div>
                            <label className="erp-label flex items-center gap-1.5">
                                <Search className="w-3.5 h-3.5 text-primary-600" />
                                بحث سريع
                            </label>
                            <div className="relative">
                                <Search
                                    size={15}
                                    className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none"
                                />
                                <input
                                    type="text"
                                    value={searchQuery}
                                    onChange={(e) => setSearchQuery(e.target.value)}
                                    placeholder="اسم المادة أو الشعبة..."
                                    className="erp-input pr-9 text-sm"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                {/* Divisions & Subjects Grid */}
                {!selectedPeriod ? (
                    <div className="erp-card py-14 px-4 text-center">
                        <Calendar className="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
                        <h3 className="text-base font-bold text-slate-800 dark:text-white mb-1">لم يتم تحديد فترة الرصد</h3>
                        <p className="text-xs text-slate-500 dark:text-slate-400">يرجى اختيار فترة الرصد من الفلاتر بالأعلى للبدء.</p>
                    </div>
                ) : filteredEntries.length === 0 ? (
                    <div className="erp-card py-14 px-4 text-center">
                        <AlertCircle className="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-3" />
                        <h3 className="text-base font-bold text-slate-800 dark:text-white mb-1">لا توجد شعب أو مواد مطابقة</h3>
                        <p className="text-xs text-slate-500 dark:text-slate-400">جرب تعديل الفلاتر أو مسح كلمة البحث.</p>
                    </div>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
                        {filteredEntries.map(({ division, subjects }) => (
                            <div
                                key={division.id}
                                className="erp-card overflow-hidden flex flex-col"
                            >
                                <div className="px-4 py-3.5 bg-slate-50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
                                    <div className="flex items-center gap-2.5 min-w-0">
                                        <div className="w-9 h-9 rounded-md bg-primary-50 dark:bg-primary-500/15 text-primary-600 dark:text-primary-400 border border-primary-100 dark:border-primary-500/25 flex items-center justify-center shrink-0">
                                            <Users size={17} />
                                        </div>
                                        <div className="min-w-0">
                                            <h3 className="font-bold text-sm text-slate-900 dark:text-white truncate">
                                                {division.grade?.name} - {division.name}
                                            </h3>
                                            {division.branch?.name && branches.length > 1 && (
                                                <p className="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                                    {division.branch.name}
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                    <span className="px-2 py-0.5 rounded text-[11px] font-bold bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 tabular-nums shrink-0">
                                        {subjects.length} مواد
                                    </span>
                                </div>

                                <div className="p-3.5 flex flex-col gap-2 flex-1">
                                    {subjects.length > 0 ? (
                                        subjects.map((assignment) => (
                                            <Link
                                                key={assignment.id}
                                                href={route('academic.monthly-grades.entry', {
                                                    division: division.id,
                                                    subject_id: assignment.subject_id,
                                                    period: selectedPeriod,
                                                })}
                                                className="flex items-center justify-between px-3.5 py-2.5 rounded-md border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900/40 hover:border-primary-400 hover:bg-primary-50/40 dark:hover:bg-primary-500/10 transition-colors group"
                                            >
                                                <span className="text-sm font-semibold text-slate-700 dark:text-slate-200 group-hover:text-primary-700 dark:group-hover:text-primary-300">
                                                    {assignment.subject?.name}
                                                </span>
                                                <ChevronLeft className="w-4 h-4 text-slate-400 group-hover:text-primary-600 dark:group-hover:text-primary-400" />
                                            </Link>
                                        ))
                                    ) : (
                                        <div className="flex-1 flex flex-col items-center justify-center text-center py-6 text-slate-400">
                                            <AlertCircle className="w-5 h-5 text-amber-500 mb-1.5" />
                                            <p className="text-xs font-bold text-slate-600 dark:text-slate-400">لا توجد مواد مسندة</p>
                                        </div>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
