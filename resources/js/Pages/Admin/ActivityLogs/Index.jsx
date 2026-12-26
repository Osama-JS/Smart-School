import React, { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, router, useForm } from '@inertiajs/react';
import {
    Activity, Search, Filter, Eye, Clock, User,
    Database, MapPin, Plus, Edit2, Trash2, ShieldAlert,
    History, CheckCircle2, BarChart3, Archive, Save, RefreshCw, X
} from 'lucide-react';
import Swal from 'sweetalert2';
import Modal from '@/Components/Modal';
import SelectInput from '@/Components/SelectInput';

function Pagination({ data }) {
    if (!data || data.last_page <= 1) return null;
    return (
        <div className="px-5 py-3 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-900/40 flex-wrap gap-3 no-print">
            <p className="text-xs text-slate-600 dark:text-slate-400 font-medium tabular-nums">
                عرض {data.from ?? 0} إلى {data.to ?? 0} من أصل {data.total}
            </p>
            <div className="flex items-center gap-1 flex-wrap">
                {data.links.map((link, i) => (
                    <button
                        key={i}
                        disabled={!link.url || link.active}
                        onClick={() => link.url && router.get(link.url, {}, { preserveScroll: true })}
                        className={`px-2.5 py-1 text-xs font-semibold rounded border transition-colors ${
                            link.active
                                ? 'bg-primary-600 text-white border-primary-600'
                                : link.url
                                    ? 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800'
                                    : 'bg-white dark:bg-slate-900/40 text-slate-300 dark:text-slate-600 border-slate-100 dark:border-slate-800 cursor-not-allowed'
                        }`}
                        dangerouslySetInnerHTML={{ __html: link.label }}
                    />
                ))}
            </div>
        </div>
    );
}

export default function ActivityLogsIndex({
    logs,
    filters = {},
    tables = [],
    branches = [],
    departments = [],
    isSystemAdmin = false,
    logStats = null,
    retentionSettings = null,
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [action, setAction] = useState(filters.action || '');
    const [tableName, setTableName] = useState(filters.table_name || '');
    const [branchId, setBranchId] = useState(filters.branch_id || '');
    const [departmentId, setDepartmentId] = useState(filters.department_id || '');
    const [selectedLog, setSelectedLog] = useState(null);
    const [showRetentionPanel, setShowRetentionPanel] = useState(false);
    const [isPruning, setIsPruning] = useState(false);

    const retentionForm = useForm({
        log_retention_activity_days: retentionSettings?.log_retention_activity_days ?? 180,
        log_retention_login_days: retentionSettings?.log_retention_login_days ?? 180,
        log_retention_sync_days: retentionSettings?.log_retention_sync_days ?? 60,
        log_retention_slow_query_days: retentionSettings?.log_retention_slow_query_days ?? 30,
        log_archive_before_prune: Boolean(retentionSettings?.log_archive_before_prune ?? true),
    });

    const handleFilter = (e) => {
        e.preventDefault();
        router.get(route('admin.activity-logs.index'), {
            search, action, table_name: tableName, branch_id: branchId, department_id: departmentId,
        }, { preserveState: true, preserveScroll: true });
    };

    const handleSaveRetention = (e) => {
        e.preventDefault();
        retentionForm.post(route('admin.activity-logs.settings'), {
            preserveScroll: true,
            onSuccess: (page) => {
                Swal.fire({
                    icon: 'success',
                    title: page.props.flash?.success || 'تم حفظ إعدادات الاحتفاظ بالسجلات',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3500,
                    timerProgressBar: true,
                });
            },
        });
    };

    const handlePruneNow = () => {
        Swal.fire({
            title: 'تنظيف وأرشفة السجلات القديمة',
            text: 'سيتم حذف السجلات الأقدم من المدد المحددة (مع أرشفة activity_logs قبل الحذف إن كان الخيار مفعّلاً).',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#0f766e',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'تنفيذ الآن',
            cancelButtonText: 'إلغاء',
        }).then((result) => {
            if (!result.isConfirmed) return;
            setIsPruning(true);
            router.post(route('admin.activity-logs.prune'), {}, {
                preserveScroll: true,
                onSuccess: (page) => {
                    setIsPruning(false);
                    Swal.fire({
                        icon: 'success',
                        title: 'اكتمل التنظيف والأرشفة',
                        text: page.props.flash?.success || 'تم تنظيف السجلات القديمة بنجاح.',
                        confirmButtonText: 'حسناً',
                    });
                },
                onError: () => setIsPruning(false),
            });
        });
    };

    const getActionBadge = (actionStr) => {
        if (actionStr === 'إنشاء') {
            return (
                <span className="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400 text-xs font-semibold border border-emerald-200 dark:border-emerald-500/30 inline-flex items-center gap-1 w-fit">
                    <Plus size={12} strokeWidth={2.5} /> إنشاء
                </span>
            );
        }
        if (actionStr === 'تحديث') {
            return (
                <span className="px-2 py-0.5 rounded bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-400 text-xs font-semibold border border-blue-200 dark:border-blue-500/30 inline-flex items-center gap-1 w-fit">
                    <Edit2 size={12} strokeWidth={2.5} /> تحديث
                </span>
            );
        }
        if (actionStr === 'حذف') {
            return (
                <span className="px-2 py-0.5 rounded bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-400 text-xs font-semibold border border-rose-200 dark:border-rose-500/30 inline-flex items-center gap-1 w-fit">
                    <Trash2 size={12} strokeWidth={2.5} /> حذف
                </span>
            );
        }
        return (
            <span className="px-2 py-0.5 rounded bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 text-xs font-semibold border border-slate-200 dark:border-slate-700 inline-flex items-center w-fit">
                {actionStr}
            </span>
        );
    };

    const renderDiff = (log) => {
        if (!log) return null;

        const oldKeys = log.old_values ? Object.keys(log.old_values) : [];
        const newKeys = log.new_values ? Object.keys(log.new_values) : [];
        const allKeys = [...new Set([...oldKeys, ...newKeys])].filter((key) => {
            const oldVal = log.old_values ? log.old_values[key] : undefined;
            const newVal = log.new_values ? log.new_values[key] : undefined;
            return oldVal !== newVal;
        });

        return (
            <div className="space-y-4">
                <div className="flex flex-wrap items-center gap-3 p-3.5 bg-slate-50 dark:bg-slate-800/50 rounded-md border border-slate-200 dark:border-slate-700">
                    <div className="flex-1 min-w-[120px]">
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mb-1 font-semibold">المستخدم</p>
                        <p className="text-xs font-bold text-slate-800 dark:text-white flex items-center gap-1.5">
                            <User size={13} className="text-primary-600" />
                            {log.user?.name || 'النظام'}
                        </p>
                    </div>
                    <div className="w-px h-7 bg-slate-200 dark:bg-slate-700 hidden sm:block" />
                    <div className="flex-1 min-w-[120px]">
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mb-1 font-semibold">الجدول</p>
                        <p className="text-xs font-mono font-bold text-slate-800 dark:text-white flex items-center gap-1.5">
                            <Database size={13} className="text-emerald-600" />
                            {log.table_name}
                        </p>
                    </div>
                    <div className="w-px h-7 bg-slate-200 dark:bg-slate-700 hidden sm:block" />
                    <div className="flex-1 min-w-[90px]">
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mb-1 font-semibold">نوع العملية</p>
                        <div>{getActionBadge(log.action)}</div>
                    </div>
                    <div className="w-px h-7 bg-slate-200 dark:bg-slate-700 hidden sm:block" />
                    <div className="flex-1 min-w-[130px]">
                        <p className="text-[11px] text-slate-500 dark:text-slate-400 mb-1 font-semibold">تاريخ الحركة</p>
                        <p className="text-xs font-semibold text-slate-800 dark:text-white flex items-center gap-1.5 tabular-nums">
                            <Clock size={13} className="text-amber-500" />
                            <span dir="ltr">{new Date(log.created_at).toLocaleString('en-US')}</span>
                        </p>
                    </div>
                </div>

                <div className="max-h-[50vh] overflow-auto rounded-md border border-slate-200 dark:border-slate-700">
                    {allKeys.length === 0 ? (
                        <div className="p-8 text-center text-slate-500 dark:text-slate-400 bg-slate-50 dark:bg-slate-900/50 flex flex-col items-center">
                            <CheckCircle2 size={32} className="mb-2 text-emerald-500 opacity-80" />
                            <p className="font-bold text-sm text-slate-800 dark:text-slate-200">لا توجد حقول معدلة فعلياً</p>
                            <p className="text-xs mt-1">يبدو أن هذه الحركة لم تغير أي بيانات.</p>
                        </div>
                    ) : (
                        <table className="w-full text-sm border-collapse">
                            <thead className="sticky top-0 z-10">
                                <tr className="bg-slate-50 dark:bg-slate-800">
                                    <th className="text-right px-3.5 py-2.5 text-xs font-bold text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700 w-1/4">الحقل</th>
                                    <th className="text-right px-3.5 py-2.5 text-xs font-bold text-rose-700 dark:text-rose-400 border-b border-l border-slate-200 dark:border-slate-700 w-[37.5%]">القيمة القديمة</th>
                                    <th className="text-right px-3.5 py-2.5 text-xs font-bold text-emerald-700 dark:text-emerald-400 border-b border-l border-slate-200 dark:border-slate-700 w-[37.5%]">القيمة الجديدة</th>
                                </tr>
                            </thead>
                            <tbody>
                                {allKeys.map((key, i) => {
                                    const oldVal = log.old_values ? log.old_values[key] : undefined;
                                    const newVal = log.new_values ? log.new_values[key] : undefined;
                                    const oldStr = oldVal !== undefined ? (typeof oldVal === 'object' ? JSON.stringify(oldVal, null, 2) : String(oldVal)) : null;
                                    const newStr = newVal !== undefined ? (typeof newVal === 'object' ? JSON.stringify(newVal, null, 2) : String(newVal)) : null;
                                    return (
                                        <tr key={key} className={i % 2 === 0 ? 'bg-white dark:bg-slate-900' : 'bg-slate-50/50 dark:bg-slate-800/20'}>
                                            <td className="px-3.5 py-2.5 border-b border-slate-100 dark:border-slate-800 font-mono text-xs font-semibold text-slate-700 dark:text-slate-300 align-top">
                                                {key}
                                            </td>
                                            <td className="px-3.5 py-2.5 border-b border-l border-slate-100 dark:border-slate-800 text-rose-700 dark:text-rose-300 font-mono text-xs break-words whitespace-pre-wrap align-top bg-rose-50/30 dark:bg-rose-900/5">
                                                {oldStr !== null ? oldStr : <span className="opacity-40 italic">NULL</span>}
                                            </td>
                                            <td className="px-3.5 py-2.5 border-b border-l border-slate-100 dark:border-slate-800 text-emerald-700 dark:text-emerald-300 font-mono text-xs break-words whitespace-pre-wrap align-top bg-emerald-50/30 dark:bg-emerald-900/5">
                                                {newStr !== null ? newStr : <span className="opacity-40 italic">NULL</span>}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    )}
                </div>
            </div>
        );
    };

    return (
        <AdminLayout activeMenu="سجل النشاطات">
            <Head title="سجل نشاطات النظام" />

            <div className="space-y-4">
                {/* ══════════ PAGE HEADER ══════════ */}
                <div className="erp-page-header flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div className="flex items-center gap-3">
                        <div className="h-11 w-11 rounded-md bg-primary-50 dark:bg-primary-500/10 border border-primary-100 dark:border-primary-500/20 text-primary-600 dark:text-primary-400 flex items-center justify-center shrink-0">
                            <Activity size={22} strokeWidth={2.2} />
                        </div>
                        <div>
                            <h1 className="text-xl font-bold text-slate-900 dark:text-white tracking-tight">
                                سجل نشاطات النظام
                            </h1>
                            <p className="text-slate-500 dark:text-slate-400 mt-0.5 text-xs font-medium">
                                تتبع كافة حركات الإضافة والتعديل والحذف التي تمت على مستوى النظام (Audit Trail)
                            </p>
                        </div>
                    </div>

                    {isSystemAdmin && (
                        <div className="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setShowRetentionPanel((v) => !v)}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 text-xs font-semibold hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors"
                            >
                                <Archive size={14} />
                                <span>إدارة الأرشفة والاحتفاظ</span>
                            </button>
                            <button
                                type="button"
                                onClick={handlePruneNow}
                                disabled={isPruning}
                                className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold transition-colors disabled:opacity-60"
                            >
                                <RefreshCw size={14} className={isPruning ? 'animate-spin' : ''} />
                                <span>{isPruning ? 'جاري التنظيف...' : 'تنظيف وأرشفة السجلات القديمة'}</span>
                            </button>
                        </div>
                    )}
                </div>

                {/* ══════════ RETENTION & PRUNING PANEL (SYSTEM ADMIN) ══════════ */}
                {isSystemAdmin && showRetentionPanel && retentionSettings && (
                    <form
                        onSubmit={handleSaveRetention}
                        className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-5 space-y-4"
                    >
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-slate-200 dark:border-slate-800">
                            <div>
                                <h2 className="text-sm font-bold text-slate-900 dark:text-white">
                                    سياسة الاحتفاظ وتنظيف السجلات (<span className="font-mono">logs:prune</span>)
                                </h2>
                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    يُنفَّذ التنظيف تلقائياً كل يوم جمعة الساعة <span className="font-mono tabular-nums">03:00</span> صباحاً مع أرشفة اختيارية قبل الحذف
                                </p>
                            </div>
                            {retentionSettings.log_last_pruned_at && (
                                <span className="text-xs font-medium text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-2.5 py-1 rounded tabular-nums">
                                    آخر تنظيف: <span dir="ltr" className="font-mono">{retentionSettings.log_last_pruned_at}</span>
                                </span>
                            )}
                        </div>

                        {logStats && (
                            <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
                                {[
                                    { key: 'activity_logs',   label: 'سجل الأنشطة',       count: logStats.activity_logs },
                                    { key: 'user_login_logs', label: 'سجل تسجيل الدخول',  count: logStats.user_login_logs },
                                    { key: 'sync_logs',       label: 'سجل المزامنة',      count: logStats.sync_logs },
                                    { key: 'slow_queries',    label: 'الاستعلامات البطيئة', count: logStats.slow_queries },
                                ].map((item) => (
                                    <div key={item.key} className="p-3 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40">
                                        <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">{item.label}</p>
                                        <p className="text-base font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">
                                            {Number(item.count || 0).toLocaleString('en-US')} <span className="text-[11px] font-normal text-slate-400">سجل</span>
                                        </p>
                                    </div>
                                ))}
                            </div>
                        )}

                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            <div>
                                <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                    الاحتفاظ بـ activity_logs (يوم)
                                </label>
                                <input
                                    type="number" min="7" max="3650"
                                    value={retentionForm.data.log_retention_activity_days}
                                    onChange={(e) => retentionForm.setData('log_retention_activity_days', Number(e.target.value))}
                                    className="w-full px-3 py-1.5 text-xs font-semibold tabular-nums border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                    الاحتفاظ بـ user_login_logs (يوم)
                                </label>
                                <input
                                    type="number" min="7" max="3650"
                                    value={retentionForm.data.log_retention_login_days}
                                    onChange={(e) => retentionForm.setData('log_retention_login_days', Number(e.target.value))}
                                    className="w-full px-3 py-1.5 text-xs font-semibold tabular-nums border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                    الاحتفاظ بـ sync_logs (يوم)
                                </label>
                                <input
                                    type="number" min="7" max="3650"
                                    value={retentionForm.data.log_retention_sync_days}
                                    onChange={(e) => retentionForm.setData('log_retention_sync_days', Number(e.target.value))}
                                    className="w-full px-3 py-1.5 text-xs font-semibold tabular-nums border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200"
                                />
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                    الاحتفاظ بـ slow_queries (يوم)
                                </label>
                                <input
                                    type="number" min="7" max="3650"
                                    value={retentionForm.data.log_retention_slow_query_days}
                                    onChange={(e) => retentionForm.setData('log_retention_slow_query_days', Number(e.target.value))}
                                    className="w-full px-3 py-1.5 text-xs font-semibold tabular-nums border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200"
                                />
                            </div>
                        </div>

                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                            <label className="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300 cursor-pointer">
                                <input
                                    type="checkbox"
                                    checked={retentionForm.data.log_archive_before_prune}
                                    onChange={(e) => retentionForm.setData('log_archive_before_prune', e.target.checked)}
                                    className="rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                                />
                                <span>أرشفة سجلات <span className="font-mono">activity_logs</span> إلى ملف مضغوط (<span className="font-mono">.jsonl.gz</span>) قبل الحذف</span>
                            </label>

                            <button
                                type="submit"
                                disabled={retentionForm.processing}
                                className="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold transition-colors disabled:opacity-60"
                            >
                                <Save size={14} />
                                <span>{retentionForm.processing ? 'جاري الحفظ...' : 'حفظ إعدادات الاحتفاظ'}</span>
                            </button>
                        </div>
                    </form>
                )}

                {/* ══════════ ANALYTICS CARDS ══════════ */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex items-center justify-between">
                        <div>
                            <p className="text-xs font-medium text-slate-500 dark:text-slate-400">إجمالي الحركات الكلية</p>
                            <p className="text-xl font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">{logs.total || 0}</p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-primary-50 dark:bg-primary-500/10 border border-primary-100 dark:border-primary-500/20 text-primary-600 flex items-center justify-center">
                            <BarChart3 size={20} />
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex items-center justify-between">
                        <div>
                            <p className="text-xs font-medium text-slate-500 dark:text-slate-400">عمليات الإنشاء (الصفحة الحالية)</p>
                            <p className="text-xl font-bold text-emerald-600 dark:text-emerald-400 mt-0.5 tabular-nums">
                                {logs.data.filter((l) => l.action === 'إنشاء').length}
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-100 dark:border-emerald-500/20 text-emerald-600 flex items-center justify-center">
                            <Plus size={20} />
                        </div>
                    </div>
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex items-center justify-between">
                        <div>
                            <p className="text-xs font-medium text-slate-500 dark:text-slate-400">عمليات الحذف (الصفحة الحالية)</p>
                            <p className="text-xl font-bold text-rose-600 dark:text-rose-400 mt-0.5 tabular-nums">
                                {logs.data.filter((l) => l.action === 'حذف').length}
                            </p>
                        </div>
                        <div className="w-10 h-10 rounded-md bg-rose-50 dark:bg-rose-500/10 border border-rose-100 dark:border-rose-500/20 text-rose-600 flex items-center justify-center">
                            <Trash2 size={20} />
                        </div>
                    </div>
                </div>

                {/* ══════════ FILTERS ══════════ */}
                <div className="bg-white dark:bg-slate-900 p-4 rounded-lg border border-slate-200 dark:border-slate-700/80">
                    <form onSubmit={handleFilter} className="flex flex-wrap gap-3 items-end">
                        <div className="flex-1 min-w-[200px]">
                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">بحث شامل (مستخدم، جدول)</label>
                            <div className="relative">
                                <Search className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" size={16} />
                                <input
                                    type="text"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="w-full pr-9 pl-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 focus:border-primary-500 rounded-md text-xs font-medium text-slate-900 dark:text-white placeholder:text-slate-400 focus:ring-2 focus:ring-primary-500/20 transition-colors outline-none"
                                    placeholder="ابحث باسم المستخدم أو الجدول..."
                                />
                            </div>
                        </div>
                        <div className="w-full sm:w-44 flex flex-col">
                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">نوع الحركة</label>
                            <SelectInput
                                value={action}
                                onChange={(val) => setAction(val)}
                                options={[
                                    { value: '', label: 'الكل' },
                                    { value: 'إنشاء', label: 'إنشاء (Create)' },
                                    { value: 'تحديث', label: 'تحديث (Update)' },
                                    { value: 'حذف', label: 'حذف (Delete)' },
                                ]}
                            />
                        </div>
                        <div className="w-full sm:w-44 flex flex-col">
                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">الجدول (النموذج)</label>
                            <SelectInput
                                value={tableName}
                                onChange={(val) => setTableName(val)}
                                options={[
                                    { value: '', label: 'كل الجداول' },
                                    ...tables.map((tbl) => ({ value: tbl, label: tbl })),
                                ]}
                            />
                        </div>

                        {isSystemAdmin && (
                            <div className="w-full sm:w-44 flex flex-col">
                                <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">الفرع</label>
                                <SelectInput
                                    value={branchId}
                                    onChange={(val) => setBranchId(val)}
                                    options={[
                                        { value: '', label: 'كل الفروع' },
                                        ...branches.map((b) => ({ value: String(b.id), label: b.name })),
                                    ]}
                                />
                            </div>
                        )}

                        <div className="w-full sm:w-44 flex flex-col">
                            <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1.5">القسم</label>
                            <SelectInput
                                value={departmentId}
                                onChange={(val) => setDepartmentId(val)}
                                options={[
                                    { value: '', label: 'كل الأقسام' },
                                    ...departments.map((d) => ({ value: String(d.id), label: d.name })),
                                ]}
                            />
                        </div>

                        <button
                            type="submit"
                            className="w-full sm:w-auto px-5 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded font-semibold text-xs transition-colors flex items-center justify-center gap-1.5"
                        >
                            <Filter size={15} /> تصفية السجلات
                        </button>
                    </form>
                </div>

                {/* ══════════ TIMELINE VIEW ══════════ */}
                <div className="relative pb-2">
                    {logs.data.length > 0 && (
                        <div className="absolute right-[21px] sm:right-[25px] top-4 bottom-4 w-px bg-slate-200 dark:bg-slate-800 z-0" />
                    )}

                    <div className="space-y-3 relative z-10">
                        {logs.data.map((log) => (
                            <div key={log.id} className="relative pr-12 sm:pr-14">
                                {/* Timeline Dot */}
                                <div className={`absolute right-3 sm:right-4 top-4 w-5 h-5 rounded-full border-2 border-white dark:border-slate-950 flex items-center justify-center z-10 ${
                                    log.action === 'إنشاء' ? 'bg-emerald-500' :
                                    log.action === 'تحديث' ? 'bg-blue-500' :
                                    log.action === 'حذف' ? 'bg-rose-500' : 'bg-slate-400'
                                }`}>
                                    {log.action === 'إنشاء' && <Plus size={10} className="text-white" strokeWidth={3.5} />}
                                    {log.action === 'تحديث' && <Edit2 size={10} className="text-white" strokeWidth={3.5} />}
                                    {log.action === 'حذف' && <Trash2 size={10} className="text-white" strokeWidth={3.5} />}
                                    {log.action !== 'إنشاء' && log.action !== 'تحديث' && log.action !== 'حذف' && <Activity size={10} className="text-white" strokeWidth={3} />}
                                </div>

                                {/* Card */}
                                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 hover:border-slate-300 dark:hover:border-slate-600 transition-colors">
                                    <div className="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                                        <div className="flex gap-3 items-start xl:items-center">
                                            <div className="w-9 h-9 rounded-md bg-slate-50 dark:bg-slate-800 flex items-center justify-center shrink-0 border border-slate-200 dark:border-slate-700">
                                                <User size={16} className="text-primary-600 dark:text-primary-400" />
                                            </div>
                                            <div>
                                                <p className="text-xs font-semibold text-slate-800 dark:text-slate-100 leading-relaxed flex flex-wrap items-center gap-1.5">
                                                    <span className="text-slate-500 dark:text-slate-400 font-normal">قام</span>
                                                    <span className="text-primary-700 dark:text-primary-400 bg-primary-50 dark:bg-primary-900/20 px-1.5 py-0.5 rounded border border-primary-100 dark:border-primary-800/40">
                                                        {log.user?.name || 'النظام (System)'}
                                                    </span>
                                                    <span className="text-slate-500 dark:text-slate-400 font-normal">بإجراء عملية</span>
                                                    <span className={`font-semibold px-1.5 py-0.5 rounded border ${
                                                        log.action === 'إنشاء' ? 'bg-emerald-50 border-emerald-200 text-emerald-700 dark:bg-emerald-500/15 dark:border-emerald-500/30 dark:text-emerald-400' :
                                                        log.action === 'تحديث' ? 'bg-blue-50 border-blue-200 text-blue-700 dark:bg-blue-500/15 dark:border-blue-500/30 dark:text-blue-400' :
                                                        log.action === 'حذف' ? 'bg-rose-50 border-rose-200 text-rose-700 dark:bg-rose-500/15 dark:border-rose-500/30 dark:text-rose-400' :
                                                        'bg-slate-100 border-slate-200 text-slate-700 dark:bg-slate-700 dark:border-slate-600 dark:text-slate-200'
                                                    }`}>{log.action}</span>
                                                    <span className="text-slate-500 dark:text-slate-400 font-normal">في جدول</span>
                                                    <span className="font-mono bg-slate-50 dark:bg-slate-800 px-1.5 py-0.5 rounded border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 inline-flex items-center gap-1">
                                                        <Database size={10} className="opacity-60" />
                                                        {log.table_name}
                                                    </span>
                                                </p>
                                                <div className="flex flex-wrap items-center gap-3 mt-2 text-[11px] font-medium text-slate-500 dark:text-slate-400">
                                                    <span className="flex items-center gap-1 tabular-nums">
                                                        <Clock size={12} className="text-primary-500" />
                                                        <span dir="ltr">{new Date(log.created_at).toLocaleString('en-US', { hour12: true, dateStyle: 'medium', timeStyle: 'short' })}</span>
                                                    </span>
                                                    <span className="flex items-center gap-1">
                                                        <MapPin size={12} className="text-emerald-500" /> {log.branch?.name || 'النظام العام'}
                                                    </span>
                                                    <span className="flex items-center gap-1 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-1.5 py-0.5 rounded tabular-nums">
                                                        <ShieldAlert size={11} className="text-amber-500" /> معرف الحركة: #{log.id}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                        <div className="shrink-0 mr-12 xl:mr-0">
                                            <button
                                                onClick={() => setSelectedLog(log)}
                                                className="w-full xl:w-auto flex items-center justify-center gap-1.5 px-3.5 py-1.5 rounded bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-primary-50 dark:hover:bg-primary-900/20 hover:text-primary-700 dark:hover:text-primary-400 transition-colors font-semibold text-xs border border-slate-200 dark:border-slate-700 hover:border-primary-200 dark:hover:border-primary-700"
                                            >
                                                <Eye size={14} /> تفاصيل التغييرات
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        ))}

                        {logs.data.length === 0 && (
                            <div className="p-12 text-center bg-white dark:bg-slate-900 rounded-lg border border-dashed border-slate-300 dark:border-slate-700">
                                <div className="flex flex-col items-center justify-center">
                                    <div className="w-16 h-16 bg-slate-50 dark:bg-slate-800 rounded-md flex items-center justify-center mb-4 border border-slate-200 dark:border-slate-700">
                                        <History size={30} className="text-slate-400" />
                                    </div>
                                    <p className="font-bold text-base text-slate-900 dark:text-slate-100 mb-1">لا يوجد سجلات في هذا النطاق الزمني</p>
                                    <p className="text-slate-500 dark:text-slate-400 font-medium text-xs">حاول تغيير خيارات البحث أو الفلترة للحصول على نتائج.</p>
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                {logs.data.length > 0 && (
                    <div className="bg-white dark:bg-slate-900 rounded-lg overflow-hidden border border-slate-200 dark:border-slate-700/80">
                        <Pagination data={logs} />
                    </div>
                )}
            </div>

            {/* ══════════ DETAILS MODAL ══════════ */}
            <Modal show={!!selectedLog} onClose={() => setSelectedLog(null)} maxWidth="2xl">
                <div className="bg-white dark:bg-slate-900 w-full overflow-hidden">
                    <div className="p-5">
                        <div className="flex items-center justify-between mb-4 pb-3 border-b border-slate-200 dark:border-slate-800">
                            <div className="flex items-center gap-2.5">
                                <div className="w-9 h-9 rounded-md bg-primary-50 text-primary-600 dark:bg-primary-900/20 dark:text-primary-400 border border-primary-100 dark:border-primary-800/40 flex items-center justify-center">
                                    <Activity size={18} />
                                </div>
                                <div>
                                    <h2 className="text-base font-bold text-slate-900 dark:text-white">تفاصيل الحركة والتغييرات</h2>
                                    <p className="text-xs text-slate-500">مقارنة بين البيانات السابقة والحالية</p>
                                </div>
                            </div>
                            <button
                                onClick={() => setSelectedLog(null)}
                                className="w-8 h-8 flex items-center justify-center rounded bg-slate-50 dark:bg-slate-800 text-slate-500 hover:text-slate-700 dark:hover:text-slate-200 border border-slate-200 dark:border-slate-700 transition-colors"
                            >
                                <X size={16} />
                            </button>
                        </div>
                        {renderDiff(selectedLog)}
                    </div>
                </div>
            </Modal>
        </AdminLayout>
    );
}
