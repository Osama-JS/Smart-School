import React, { useState, useEffect, useRef } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, Link, router } from '@inertiajs/react';
import {
    Search, Plus, HeartPulse, Activity, Clock, ShieldAlert,
    FileText, AlertCircle, LogOut, Eye, Edit2, Trash2, X, User
} from 'lucide-react';
import Modal from '@/Components/Modal';
import Swal from 'sweetalert2';
import axios from 'axios';
import debounce from 'lodash/debounce';

export default function Index({
    recentVisits = [],
    todayVisitsCount = 0,
    monthEmergenciesCount,
    monthSentHomeCount,
}) {
    const [searchQuery, setSearchQuery] = useState('');
    const [searchResults, setSearchResults] = useState([]);
    const [isSearching, setIsSearching] = useState(false);
    const [showDropdown, setShowDropdown] = useState(false);
    const [selectedVisit, setSelectedVisit] = useState(null);
    const searchRef = useRef(null);

    const handleDeleteVisit = (visit) => {
        Swal.fire({
            title: 'حذف سجل الزيارة',
            text: `هل أنت متأكد من حذف زيارة الطالب (${visit.student?.name || ''})؟ لا يمكن التراجع عن هذا الإجراء.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'نعم، احذف',
            cancelButtonText: 'إلغاء',
        }).then((result) => {
            if (result.isConfirmed) {
                router.delete(route('clinic.visits.destroy', visit.id), {
                    preserveScroll: true,
                    onSuccess: () => {
                        if (selectedVisit?.id === visit.id) setSelectedVisit(null);
                        Swal.fire({
                            icon: 'success',
                            title: 'تم حذف الزيارة بنجاح',
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 3000,
                        });
                    },
                });
            }
        });
    };

    const emergenciesCount = monthEmergenciesCount ?? recentVisits.filter((v) => v.status === 'emergency').length;
    const sentHomeCount = monthSentHomeCount ?? recentVisits.filter((v) => v.status === 'sent_home').length;

    useEffect(() => {
        const handleClickOutside = (event) => {
            if (searchRef.current && !searchRef.current.contains(event.target)) {
                setShowDropdown(false);
            }
        };
        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, []);

    const handleSearch = useRef(
        debounce(async (query) => {
            if (!query || query.length < 2) {
                setSearchResults([]);
                setShowDropdown(false);
                return;
            }
            setIsSearching(true);
            try {
                const response = await axios.get(route('clinic.search-students'), { params: { query } });
                setSearchResults(response.data);
                setShowDropdown(true);
            } catch (error) {
                console.error('Error searching students', error);
            } finally {
                setIsSearching(false);
            }
        }, 400)
    ).current;

    useEffect(() => () => handleSearch.cancel(), [handleSearch]);

    const onSearchChange = (e) => {
        const value = e.target.value;
        setSearchQuery(value);
        if (value.length < 2) {
            setShowDropdown(false);
            setSearchResults([]);
        }
        handleSearch(value);
    };

    const getInitials = (name) => {
        if (!name) return 'ط';
        const parts = name.trim().split(/\s+/);
        if (parts.length >= 2) return `${parts[0][0]}${parts[1][0]}`;
        return name.substring(0, 2);
    };

    const getStatusBadge = (status) => {
        switch (status) {
            case 'returned_to_class':
                return (
                    <span className="inline-flex items-center gap-1.5 px-2 py-0.5 text-xs font-bold bg-emerald-50 dark:bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/25 rounded">
                        <span className="w-1.5 h-1.5 rounded-full bg-emerald-500" />
                        عاد للفصل
                    </span>
                );
            case 'sent_home':
                return (
                    <span className="inline-flex items-center gap-1.5 px-2 py-0.5 text-xs font-bold bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/25 rounded">
                        <span className="w-1.5 h-1.5 rounded-full bg-amber-500" />
                        غادر للمنزل
                    </span>
                );
            case 'emergency':
                return (
                    <span className="inline-flex items-center gap-1.5 px-2 py-0.5 text-xs font-bold bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/25 rounded">
                        <span className="w-1.5 h-1.5 rounded-full bg-rose-500" />
                        حالة طارئة
                    </span>
                );
            default:
                return (
                    <span className="inline-flex items-center px-2 py-0.5 text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 rounded">
                        غير محدد
                    </span>
                );
        }
    };

    return (
        <AdminLayout activeMenu="لوحة العيادة">
            <Head title="العيادة المدرسية | النظام الإداري" />

            <div className="space-y-6 animate-fade-in">
                {/* Unified Page Header (matches academic/students) */}
                <div className="erp-page-header">
                    <div className="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div className="flex items-center gap-4">
                            <div className="erp-page-header-icon">
                                <HeartPulse size={24} strokeWidth={1.8} />
                            </div>
                            <div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
                                        العيادة المدرسية
                                    </h1>
                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded text-xs font-bold bg-primary-50 text-primary-700 border border-primary-200 dark:bg-primary-500/15 dark:text-primary-300 dark:border-primary-500/25 tabular-nums">
                                        {todayVisitsCount} زيارة اليوم
                                    </span>
                                </div>
                                <p className="text-xs sm:text-sm font-semibold text-slate-500 dark:text-slate-400 mt-1">
                                    إدارة السجلات الطبية للطلاب ومتابعة الزيارات اليومية والحالات الطارئة
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                            <Link href={route('clinic.visits.create')} className="erp-btn erp-btn-primary">
                                <Plus size={16} />
                                <span>تسجيل زيارة جديدة</span>
                            </Link>
                        </div>
                    </div>
                </div>

                {/* Stats Row */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div className="stat-card primary flex items-center justify-between">
                        <div>
                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">إجمالي زيارات اليوم</p>
                            <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">
                                {todayVisitsCount}
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-primary-50 dark:bg-primary-500/10 text-primary-600 dark:text-primary-400 border border-primary-100 dark:border-primary-500/20 flex items-center justify-center shrink-0">
                            <Activity size={19} />
                        </div>
                    </div>

                    <div className="stat-card danger flex items-center justify-between">
                        <div>
                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">حالات طارئة (هذا الشهر)</p>
                            <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">
                                {emergenciesCount}
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-rose-50 dark:bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-100 dark:border-rose-500/20 flex items-center justify-center shrink-0">
                            <ShieldAlert size={19} />
                        </div>
                    </div>

                    <div className="stat-card warning flex items-center justify-between">
                        <div>
                            <p className="text-xs font-bold text-slate-500 dark:text-slate-400">غادر للمنزل (هذا الشهر)</p>
                            <p className="text-2xl font-black text-slate-900 dark:text-white mt-1 tabular-nums">
                                {sentHomeCount}
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-amber-50 dark:bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-100 dark:border-amber-500/20 flex items-center justify-center shrink-0">
                            <LogOut size={19} />
                        </div>
                    </div>
                </div>

                {/* Quick Medical Record Search */}
                <div className="erp-card p-5 relative z-20">
                    <div className="flex items-center gap-2.5 mb-3">
                        <div className="w-8 h-8 rounded-md bg-primary-50 dark:bg-primary-500/10 text-primary-600 dark:text-primary-400 border border-primary-100 dark:border-primary-500/20 flex items-center justify-center">
                            <Search size={16} />
                        </div>
                        <div>
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white">البحث السريع عن السجل الطبي</h2>
                            <p className="text-xs text-slate-500 dark:text-slate-400">ابحث باسم الطالب أو رقم الهوية لفتح ملفه الطبي أو تسجيل زيارة</p>
                        </div>
                    </div>

                    <div className="relative" ref={searchRef}>
                        <Search className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-400 pointer-events-none" />
                        <input
                            type="text"
                            className="erp-input pr-9 pl-10"
                            placeholder="ابحث باسم الطالب أو رقم الهوية..."
                            value={searchQuery}
                            onChange={onSearchChange}
                            onFocus={() => {
                                if (searchQuery.length >= 2) setShowDropdown(true);
                            }}
                        />
                        {isSearching && (
                            <div className="absolute inset-y-0 left-0 flex items-center pl-3">
                                <div className="animate-spin h-4 w-4 border-2 border-primary-500 rounded-full border-t-transparent" />
                            </div>
                        )}

                        {showDropdown && (
                            <div className="absolute top-full left-0 right-0 mt-1.5 bg-white dark:bg-[#121820] rounded-lg shadow-lg border border-slate-200 dark:border-slate-700 overflow-hidden z-50">
                                {searchResults.length > 0 ? (
                                    <ul className="max-h-80 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                        {searchResults.map((student) => (
                                            <li
                                                key={student.id}
                                                className="px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors"
                                            >
                                                <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                                    <div className="flex items-center gap-3 min-w-0">
                                                        <div className="w-9 h-9 rounded-full bg-primary-50 dark:bg-primary-500/15 text-primary-700 dark:text-primary-300 border border-primary-200 dark:border-primary-500/25 flex items-center justify-center font-bold text-xs shrink-0">
                                                            {getInitials(student.name)}
                                                        </div>
                                                        <div className="min-w-0">
                                                            <p className="font-bold text-slate-900 dark:text-white text-sm truncate">
                                                                {student.name}
                                                            </p>
                                                            <div className="flex flex-wrap items-center gap-2 text-[11px] font-semibold text-slate-500 dark:text-slate-400 mt-0.5">
                                                                <span>
                                                                    {student.grade?.name || '-'}
                                                                    {student.division?.name ? ` - ${student.division.name}` : ''}
                                                                </span>
                                                                {student.national_id && (
                                                                    <>
                                                                        <span className="text-slate-300 dark:text-slate-600">•</span>
                                                                        <span className="font-mono tabular-nums">{student.national_id}</span>
                                                                    </>
                                                                )}
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <div className="flex items-center gap-2 shrink-0">
                                                        <Link
                                                            href={route('clinic.records.show', student.id)}
                                                            className="erp-btn erp-btn-secondary !min-h-[34px] !py-1.5 !px-3 text-xs"
                                                        >
                                                            <FileText size={14} />
                                                            <span>السجل</span>
                                                        </Link>
                                                        <Link
                                                            href={route('clinic.visits.create', { student_id: student.id })}
                                                            className="erp-btn erp-btn-primary !min-h-[34px] !py-1.5 !px-3 text-xs"
                                                        >
                                                            <Plus size={14} />
                                                            <span>زيارة</span>
                                                        </Link>
                                                    </div>
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                ) : (
                                    !isSearching && (
                                        <div className="p-8 text-center">
                                            <AlertCircle size={24} className="mx-auto text-slate-400 mb-2" />
                                            <p className="font-bold text-slate-700 dark:text-slate-200 text-sm">
                                                لا توجد نتائج مطابقة لبحثك
                                            </p>
                                            <p className="text-xs text-slate-500 dark:text-slate-400 mt-1">
                                                تأكد من كتابة الاسم أو رقم الهوية بشكل صحيح.
                                            </p>
                                        </div>
                                    )
                                )}
                            </div>
                        )}
                    </div>
                </div>

                {/* Recent Visits Table */}
                <div className="erp-table-wrapper">
                    <div className="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                        <div className="flex items-center gap-2.5">
                            <Clock size={18} className="text-slate-500 dark:text-slate-400" />
                            <h2 className="text-sm font-bold text-slate-900 dark:text-white">أحدث الزيارات</h2>
                            <span className="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 tabular-nums">
                                {recentVisits.length}
                            </span>
                        </div>
                    </div>

                    <div className="erp-table-scroll">
                        <table className="erp-table">
                            <thead>
                                <tr>
                                    <th>الطالب</th>
                                    <th>التاريخ والوقت</th>
                                    <th>الأعراض</th>
                                    <th>الإجراء المتخذ</th>
                                    <th>الحالة</th>
                                    <th className="text-center">الإجراءات</th>
                                </tr>
                            </thead>
                            <tbody>
                                {recentVisits.length > 0 ? (
                                    recentVisits.map((visit) => (
                                        <tr key={visit.id}>
                                            <td className="whitespace-nowrap">
                                                <div className="flex items-center gap-2.5">
                                                    <div className="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 flex items-center justify-center font-bold text-xs shrink-0">
                                                        {getInitials(visit.student?.name)}
                                                    </div>
                                                    <Link
                                                        href={route('clinic.records.show', visit.student_id)}
                                                        className="font-bold text-slate-800 dark:text-slate-100 hover:text-primary-600 dark:hover:text-primary-400 transition-colors"
                                                    >
                                                        {visit.student?.name}
                                                    </Link>
                                                </div>
                                            </td>
                                            <td className="whitespace-nowrap text-xs font-semibold tabular-nums">
                                                <div className="text-slate-700 dark:text-slate-200">
                                                    {new Date(visit.visited_at).toLocaleDateString('ar-SA')}
                                                </div>
                                                <div className="text-slate-400 mt-0.5">
                                                    {new Date(visit.visited_at).toLocaleTimeString('ar-SA', {
                                                        hour: '2-digit',
                                                        minute: '2-digit',
                                                    })}
                                                </div>
                                            </td>
                                            <td className="max-w-xs truncate text-slate-700 dark:text-slate-300" title={visit.symptoms}>
                                                {visit.symptoms || '-'}
                                            </td>
                                            <td className="max-w-xs truncate text-slate-700 dark:text-slate-300" title={visit.action_taken}>
                                                {visit.action_taken || '-'}
                                            </td>
                                            <td className="whitespace-nowrap">{getStatusBadge(visit.status)}</td>
                                            <td className="whitespace-nowrap text-center">
                                                <div className="inline-flex items-center gap-1.5">
                                                    <button
                                                        type="button"
                                                        onClick={() => setSelectedVisit(visit)}
                                                        title="عرض تفاصيل الزيارة"
                                                        className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                                                    >
                                                        <Eye size={14} />
                                                    </button>
                                                    <Link
                                                        href={route('clinic.visits.edit', visit.id)}
                                                        title="تعديل الزيارة"
                                                        className="p-1.5 rounded border border-primary-200 dark:border-primary-500/30 text-primary-600 dark:text-primary-400 hover:bg-primary-50 dark:hover:bg-primary-500/10 transition-colors"
                                                    >
                                                        <Edit2 size={14} />
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onClick={() => handleDeleteVisit(visit)}
                                                        title="حذف الزيارة"
                                                        className="p-1.5 rounded border border-rose-200 dark:border-rose-500/30 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/10 transition-colors"
                                                    >
                                                        <Trash2 size={14} />
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))
                                ) : (
                                    <tr>
                                        <td colSpan="6" className="text-center py-12 text-slate-500 dark:text-slate-400">
                                            <HeartPulse size={28} className="mx-auto text-slate-300 dark:text-slate-600 mb-2" />
                                            <p className="font-bold text-sm">لا توجد زيارات مسجّلة حتى الآن</p>
                                            <p className="text-xs mt-1">ابدأ بتسجيل أول زيارة عبر زر «تسجيل زيارة جديدة» بالأعلى.</p>
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {/* Visit Details Modal */}
            <Modal show={Boolean(selectedVisit)} onClose={() => setSelectedVisit(null)} maxWidth="md">
                {selectedVisit && (
                    <div className="p-5 space-y-4">
                        <div className="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-slate-800">
                            <div className="flex items-center gap-2.5">
                                <div className="w-9 h-9 rounded-md bg-primary-50 dark:bg-primary-500/10 border border-primary-200 dark:border-primary-500/25 text-primary-600 flex items-center justify-center">
                                    <HeartPulse size={18} />
                                </div>
                                <div>
                                    <h3 className="text-sm font-bold text-slate-900 dark:text-white">
                                        تفاصيل زيارة العيادة #{selectedVisit.id}
                                    </h3>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">
                                        {selectedVisit.student?.name}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setSelectedVisit(null)}
                                className="p-1.5 rounded border border-slate-200 dark:border-slate-700 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                            >
                                <X size={15} />
                            </button>
                        </div>

                        <div className="grid grid-cols-2 gap-3 text-xs">
                            <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                                <p className="text-slate-500 mb-1">التاريخ والوقت</p>
                                <p className="font-bold text-slate-800 dark:text-slate-100 tabular-nums" dir="ltr">
                                    {new Date(selectedVisit.visited_at).toLocaleString('en-CA', { hour12: false })}
                                </p>
                            </div>
                            <div className="p-3 rounded-md bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700">
                                <p className="text-slate-500 mb-1">الحالة</p>
                                <div>{getStatusBadge(selectedVisit.status)}</div>
                            </div>
                        </div>

                        <div className="space-y-3 text-xs">
                            <div className="p-3 rounded-md border border-slate-200 dark:border-slate-700">
                                <p className="font-bold text-slate-600 dark:text-slate-400 mb-1">الشكوى / الأعراض</p>
                                <p className="text-slate-800 dark:text-slate-100 leading-relaxed whitespace-pre-wrap">
                                    {selectedVisit.symptoms || '—'}
                                </p>
                            </div>
                            <div className="p-3 rounded-md border border-slate-200 dark:border-slate-700">
                                <p className="font-bold text-slate-600 dark:text-slate-400 mb-1">الإجراء المتخذ</p>
                                <p className="text-slate-800 dark:text-slate-100 leading-relaxed whitespace-pre-wrap">
                                    {selectedVisit.action_taken || '—'}
                                </p>
                            </div>
                            {selectedVisit.nurse_name && (
                                <p className="text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
                                    <User size={13} />
                                    <span>الممرض / المسجّل: {selectedVisit.nurse_name}</span>
                                </p>
                            )}
                        </div>

                        <div className="flex items-center justify-end gap-2 pt-3 border-t border-slate-200 dark:border-slate-800">
                            <Link
                                href={route('clinic.records.show', selectedVisit.student_id)}
                                className="erp-btn erp-btn-secondary text-xs"
                            >
                                <FileText size={14} />
                                <span>الملف الطبي</span>
                            </Link>
                            <Link
                                href={route('clinic.visits.edit', selectedVisit.id)}
                                className="erp-btn erp-btn-primary text-xs"
                            >
                                <Edit2 size={14} />
                                <span>تعديل الزيارة</span>
                            </Link>
                        </div>
                    </div>
                )}
            </Modal>
        </AdminLayout>
    );
}
