import React, { useState, useMemo } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Head, useForm, router } from '@inertiajs/react';
import {
    Database, Download, Trash2, PlusCircle, Clock,
    CheckCircle2, AlertTriangle, Shield, HardDrive, Calendar,
    RotateCcw, Archive, Layers, Info, Search,
    X, RefreshCw, ServerCrash, UploadCloud, Lock, FileUp,
    Cloud, Settings2, Save, FileArchive, ShieldCheck
} from 'lucide-react';
import Swal from 'sweetalert2';
import Modal from '@/Components/Modal';
import SecondaryButton from '@/Components/SecondaryButton';
import DangerButton from '@/Components/DangerButton';

export default function BackupsIndex({
    backups = [],
    stats = {},
    settings = {},
    offsite_configured = false,
}) {
    const { post } = useForm();

    const [isGenerating, setIsGenerating]       = useState(false);
    const [deletingFile, setDeletingFile]       = useState(null);
    const [showDeleteAll, setShowDeleteAll]     = useState(false);
    const [isPruning, setIsPruning]             = useState(false);
    const [searchQuery, setSearchQuery]         = useState('');
    const [sortBy, setSortBy]                   = useState('date_desc');
    const [selectedBackups, setSelectedBackups] = useState(new Set());
    const [isBulkDeleting, setIsBulkDeleting]   = useState(false);

    // ─── Auto-backup settings form ───────────────────────────────
    const settingsForm = useForm({
        backup_auto_enabled: Boolean(settings.backup_auto_enabled ?? true),
        backup_compress: Boolean(settings.backup_compress ?? true),
        backup_encrypt: Boolean(settings.backup_encrypt ?? false),
        backup_retention_days: settings.backup_retention_days ?? 14,
        backup_min_keep: settings.backup_min_keep ?? 3,
        backup_offsite_enabled: Boolean(settings.backup_offsite_enabled ?? false),
    });

    // ─── Delete-all password form ────────────────────────────────
    const deleteAllForm = useForm({
        password: '',
    });

    // ─── Restore state ───────────────────────────────────────────
    const [restoreTarget, setRestoreTarget] = useState(null); // null | { type: 'internal', backup } | { type: 'external' }
    const [isDragging, setIsDragging]       = useState(false);
    const restoreForm = useForm({
        password: '',
        backup_file: null,
        save_copy: false,
    });

    const isSupportedFile = (name) => /\.sql(\.gz(\.enc)?)?$/i.test(name || '');

    // ─── Computed list ───────────────────────────────────────────
    const displayedBackups = useMemo(() => {
        let list = [...backups];

        if (searchQuery.trim()) {
            const q = searchQuery.toLowerCase();
            list = list.filter((b) => b.name.toLowerCase().includes(q));
        }

        switch (sortBy) {
            case 'date_asc':  list.sort((a, b) => a.timestamp - b.timestamp); break;
            case 'date_desc': list.sort((a, b) => b.timestamp - a.timestamp); break;
            case 'size_asc':  list.sort((a, b) => a.size_bytes - b.size_bytes); break;
            case 'size_desc': list.sort((a, b) => b.size_bytes - a.size_bytes); break;
            case 'name_asc':  list.sort((a, b) => a.name.localeCompare(b.name)); break;
            default: break;
        }

        return list;
    }, [backups, searchQuery, sortBy]);

    const allSelected = displayedBackups.length > 0 &&
        displayedBackups.every((b) => selectedBackups.has(b.name));

    const toggleSelectAll = () => {
        if (allSelected) {
            setSelectedBackups(new Set());
        } else {
            setSelectedBackups(new Set(displayedBackups.map((b) => b.name)));
        }
    };

    const toggleSelect = (name) => {
        const next = new Set(selectedBackups);
        next.has(name) ? next.delete(name) : next.add(name);
        setSelectedBackups(next);
    };

    const openInternalRestore = (backup) => {
        restoreForm.reset();
        restoreForm.clearErrors();
        setRestoreTarget({ type: 'internal', backup });
    };

    const openExternalRestore = () => {
        restoreForm.reset();
        restoreForm.clearErrors();
        setRestoreTarget({ type: 'external' });
    };

    const closeRestoreModal = () => {
        if (restoreForm.processing) return;
        setRestoreTarget(null);
        restoreForm.reset();
        restoreForm.clearErrors();
    };

    const handleExternalFileSelect = (file) => {
        if (!file) return;
        if (!isSupportedFile(file.name)) {
            restoreForm.setError('backup_file', 'الصيغ المدعومة فقط: .sql أو .sql.gz أو .sql.gz.enc');
            return;
        }
        restoreForm.clearErrors('backup_file');
        restoreForm.setData('backup_file', file);
    };

    const handleRestoreSubmit = (e) => {
        e.preventDefault();
        if (!restoreTarget) return;

        const targetUrl = restoreTarget.type === 'internal'
            ? route('admin.backups.restore.internal', restoreTarget.backup.name)
            : route('admin.backups.restore.external');

        restoreForm.post(targetUrl, {
            forceFormData: restoreTarget.type === 'external',
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash || {};
                if (flash.error) {
                    Swal.fire({
                        icon: 'error',
                        title: 'تعذرت الاستعادة',
                        text: flash.error,
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#ef4444',
                    });
                } else {
                    setRestoreTarget(null);
                    restoreForm.reset();
                    Swal.fire({
                        icon: 'success',
                        title: 'تمت الاستعادة بنجاح',
                        text: flash.success || 'تمت استعادة قاعدة البيانات بنجاح.',
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#10b981',
                    });
                }
            },
            onError: (errors) => {
                if (!errors.password && !errors.backup_file) {
                    Swal.fire({
                        icon: 'error',
                        title: 'خطأ في العملية',
                        text: 'تعذر تنفيذ الاستعادة، يرجى المحاولة مجدداً.',
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#ef4444',
                    });
                }
            },
        });
    };

    // ─── Actions ─────────────────────────────────────────────────
    const handleSaveSettings = (e) => {
        e.preventDefault();
        settingsForm.post(route('admin.backups.settings'), {
            preserveScroll: true,
            onSuccess: (page) => {
                const flash = page.props.flash || {};
                Swal.fire({
                    icon: 'success',
                    title: flash.success || 'تم حفظ الإعدادات بنجاح',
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
        setIsPruning(true);
        router.post(route('admin.backups.prune'), {}, {
            preserveScroll: true,
            onSuccess: (page) => {
                setIsPruning(false);
                const flash = page.props.flash || {};
                Swal.fire({
                    icon: 'success',
                    title: flash.success || 'تم فحص وتنظيف النسخ القديمة',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 4000,
                    timerProgressBar: true,
                });
            },
            onError: () => setIsPruning(false),
        });
    };

    const handleCreateBackup = () => {
        setIsGenerating(true);
        post(route('admin.backups.store'), {
            preserveScroll: true,
            onSuccess: (page) => {
                setIsGenerating(false);
                const flash = page.props.flash || {};
                if (flash.error) {
                    Swal.fire({
                        icon: 'error',
                        title: 'تعذر إنشاء النسخة',
                        text: flash.error,
                        confirmButtonText: 'حسناً',
                        confirmButtonColor: '#ef4444',
                    });
                } else {
                    Swal.fire({
                        icon: 'success',
                        title: flash.success || 'تم إنشاء النسخة بنجاح!',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 4000,
                        timerProgressBar: true,
                    });
                }
            },
            onError: () => {
                setIsGenerating(false);
                Swal.fire({
                    icon: 'error',
                    title: 'خطأ في الاتصال',
                    text: 'فشل الاتصال بالخادم، حاول مجدداً.',
                    confirmButtonText: 'حسناً',
                    confirmButtonColor: '#ef4444',
                });
            },
        });
    };

    const handleDelete = (filename) => {
        setDeletingFile(filename);
        Swal.fire({
            title: 'تأكيد الحذف',
            html: `<p class="text-sm text-slate-600">هل أنت متأكد من حذف النسخة الاحتياطية؟</p>
                   <code class="mt-2 block text-xs font-mono bg-slate-100 rounded p-2 text-slate-700">${filename}</code>`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'نعم، احذف!',
            cancelButtonText: 'إلغاء',
            customClass: { popup: 'font-[inherit]' },
        }).then((result) => {
            if (result.isConfirmed) {
                router.delete(route('admin.backups.destroy', filename), {
                    preserveScroll: true,
                    onSuccess: () => {
                        setDeletingFile(null);
                        setSelectedBackups((prev) => { const n = new Set(prev); n.delete(filename); return n; });
                        Swal.fire({
                            icon: 'success',
                            title: 'تم الحذف',
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true,
                        });
                    },
                    onError: () => setDeletingFile(null),
                });
            } else {
                setDeletingFile(null);
            }
        });
    };

    const openDeleteAllModal = () => {
        deleteAllForm.reset();
        deleteAllForm.clearErrors();
        setShowDeleteAll(true);
    };

    const closeDeleteAllModal = () => {
        if (deleteAllForm.processing) return;
        setShowDeleteAll(false);
        deleteAllForm.reset();
        deleteAllForm.clearErrors();
    };

    const handleDeleteAll = (e) => {
        e.preventDefault();
        deleteAllForm.delete(route('admin.backups.destroy-all'), {
            preserveScroll: true,
            onSuccess: (page) => {
                setShowDeleteAll(false);
                deleteAllForm.reset();
                setSelectedBackups(new Set());
                const flash = page.props.flash || {};
                Swal.fire({
                    icon: 'success',
                    title: flash.success || 'تم حذف الكل',
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3000,
                    timerProgressBar: true,
                });
            },
        });
    };

    const handleBulkDelete = () => {
        if (selectedBackups.size === 0) return;
        Swal.fire({
            title: `حذف ${selectedBackups.size} نسخة`,
            text: 'هل أنت متأكد من حذف النسخ المحددة؟ لا يمكن التراجع.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#94a3b8',
            confirmButtonText: 'نعم، احذف المحدد',
            cancelButtonText: 'إلغاء',
        }).then(async (result) => {
            if (!result.isConfirmed) return;
            setIsBulkDeleting(true);
            const names = [...selectedBackups];
            let deleted = 0;
            for (const name of names) {
                await new Promise((resolve) => {
                    router.delete(route('admin.backups.destroy', name), {
                        preserveScroll: true,
                        onSuccess: () => { deleted++; resolve(); },
                        onError: () => resolve(),
                    });
                });
            }
            setSelectedBackups(new Set());
            setIsBulkDeleting(false);
            Swal.fire({
                icon: 'success',
                title: `تم حذف ${deleted} من ${names.length} نسخة`,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
            });
        });
    };

    const statCards = [
        { icon: Layers,    label: 'إجمالي النسخ', value: stats.total_count ?? 0,         color: 'primary' },
        { icon: HardDrive, label: 'إجمالي الحجم', value: stats.total_size ?? '0 KB',     color: 'primary' },
        { icon: Clock,     label: 'آخر نسخة',     value: stats.latest_backup_age ?? '—', color: stats.latest_backup_age ? 'emerald' : 'amber' },
    ];

    return (
        <AdminLayout activeMenu="النسخ الاحتياطي">
            <Head title="إدارة النسخ الاحتياطي | لوحة تحكم النظام" />

            <div className="max-w-[100rem] space-y-4">

                {/* ══════════ HEADER ══════════ */}
                <div className="erp-page-header flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div className="flex items-center gap-3.5">
                        <div className="h-11 w-11 rounded-md bg-primary-50 dark:bg-primary-500/10 flex items-center justify-center text-primary-600 dark:text-primary-400 shrink-0 border border-primary-100 dark:border-primary-500/20">
                            <Shield size={22} strokeWidth={2.2} />
                        </div>
                        <div>
                            <h1 className="text-xl font-bold text-slate-900 dark:text-white tracking-tight">
                                إدارة النسخ الاحتياطية
                            </h1>
                            <p className="text-slate-500 dark:text-slate-400 mt-0.5 text-xs font-medium">
                                نسخ احتياطية مضغوطة ومشفّرة مع جدولة يومية وسياسة احتفاظ تلقائية
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {backups.length > 0 && (
                            <button
                                onClick={openDeleteAllModal}
                                className="flex items-center gap-1.5 px-3.5 py-2 rounded border border-red-200 dark:border-red-500/30 bg-white dark:bg-slate-900 text-red-600 dark:text-red-400 font-semibold text-xs hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors"
                            >
                                <Trash2 size={14} />
                                <span>حذف الكل</span>
                            </button>
                        )}
                        <button
                            onClick={openExternalRestore}
                            className="flex items-center gap-1.5 px-3.5 py-2 rounded border border-amber-200 dark:border-amber-500/30 bg-amber-50 dark:bg-amber-500/10 text-amber-700 dark:text-amber-300 font-semibold text-xs hover:bg-amber-100 dark:hover:bg-amber-500/20 transition-colors"
                        >
                            <UploadCloud size={14} />
                            <span>استعادة نسخة خارجية</span>
                        </button>
                        <button
                            onClick={handleCreateBackup}
                            disabled={isGenerating}
                            className={`flex items-center gap-1.5 px-4 py-2 rounded font-semibold text-xs transition-colors text-white
                                ${isGenerating ? 'bg-primary-400 cursor-not-allowed' : 'bg-primary-600 hover:bg-primary-700'}`}
                        >
                            {isGenerating ? (
                                <>
                                    <RotateCcw size={14} className="animate-spin" />
                                    <span>جاري الإنشاء...</span>
                                </>
                            ) : (
                                <>
                                    <PlusCircle size={14} />
                                    <span>إنشاء نسخة الآن</span>
                                </>
                            )}
                        </button>
                    </div>
                </div>

                {/* ══════════ STATS CARDS ══════════ */}
                <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    {statCards.map(({ icon: Icon, label, value, color }) => (
                        <div key={label} className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4 flex items-center gap-3.5">
                            <div className={`h-10 w-10 rounded-md flex items-center justify-center shrink-0 border
                                ${color === 'emerald' ? 'bg-emerald-50 dark:bg-emerald-500/10 text-emerald-600 border-emerald-100 dark:border-emerald-500/20' :
                                  color === 'amber'   ? 'bg-amber-50 dark:bg-amber-500/10 text-amber-600 border-amber-100 dark:border-amber-500/20' :
                                                        'bg-primary-50 dark:bg-primary-500/10 text-primary-600 border-primary-100 dark:border-primary-500/20'}`}>
                                <Icon size={18} />
                            </div>
                            <div>
                                <p className="text-xs font-medium text-slate-500 dark:text-slate-400">{label}</p>
                                <p className="text-lg font-bold text-slate-900 dark:text-white mt-0.5 tabular-nums">{value}</p>
                            </div>
                        </div>
                    ))}
                </div>

                {/* ══════════ AUTO-BACKUP & RETENTION SETTINGS ══════════ */}
                <form
                    onSubmit={handleSaveSettings}
                    className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-5 space-y-4"
                >
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-slate-200 dark:border-slate-800">
                        <div className="flex items-center gap-2.5">
                            <div className="h-9 w-9 rounded-md bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700">
                                <Settings2 size={16} />
                            </div>
                            <div>
                                <h2 className="text-sm font-bold text-slate-900 dark:text-white">
                                    إعدادات النسخ الاحتياطي التلقائي والاحتفاظ
                                </h2>
                                <p className="text-xs text-slate-500 dark:text-slate-400">
                                    تعمل المهمة المجدولة يومياً الساعة <span className="font-mono tabular-nums">02:00</span> صباحاً (<span className="font-mono">backups:run</span>)
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {settings.backup_last_run_at && (
                                <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded text-xs font-semibold border
                                    ${settings.backup_last_status === 'failed'
                                        ? 'bg-red-50 text-red-700 border-red-200 dark:bg-red-500/10 dark:text-red-400 dark:border-red-500/30'
                                        : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/30'}`}>
                                    {settings.backup_last_status === 'failed' ? <AlertTriangle size={12} /> : <CheckCircle2 size={12} />}
                                    <span>آخر تشغيل تلقائي:</span>
                                    <span className="font-mono tabular-nums" dir="ltr">{settings.backup_last_run_at}</span>
                                </span>
                            )}
                            <button
                                type="button"
                                onClick={handlePruneNow}
                                disabled={isPruning || backups.length === 0}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-semibold hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors disabled:opacity-50"
                            >
                                <RefreshCw size={13} className={isPruning ? 'animate-spin' : ''} />
                                <span>تنظيف النسخ القديمة الآن</span>
                            </button>
                        </div>
                    </div>

                    {settings.backup_last_status === 'failed' && settings.backup_last_error && (
                        <div className="bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 rounded-md px-3.5 py-2.5 text-xs text-red-700 dark:text-red-300 font-medium">
                            <span className="font-bold">سبب آخر فشل: </span>
                            {settings.backup_last_error}
                        </div>
                    )}

                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-3">
                        <label className="flex items-start gap-2.5 p-3 rounded-md border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-800/30 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={settingsForm.data.backup_auto_enabled}
                                onChange={(e) => settingsForm.setData('backup_auto_enabled', e.target.checked)}
                                className="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                            />
                            <div>
                                <p className="text-xs font-bold text-slate-800 dark:text-slate-100">تفعيل الجدولة اليومية</p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">إنشاء نسخة يومية تلقائياً وتنبيه المدير عند الفشل</p>
                            </div>
                        </label>

                        <label className="flex items-start gap-2.5 p-3 rounded-md border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-800/30 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={settingsForm.data.backup_compress}
                                onChange={(e) => settingsForm.setData('backup_compress', e.target.checked)}
                                className="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                            />
                            <div>
                                <p className="text-xs font-bold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                                    <FileArchive size={13} className="text-primary-600" />
                                    ضغط GZIP (.sql.gz)
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">تقليص حجم ملف النسخة بنسبة 75%–85%</p>
                            </div>
                        </label>

                        <label className="flex items-start gap-2.5 p-3 rounded-md border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-800/30 cursor-pointer">
                            <input
                                type="checkbox"
                                checked={settingsForm.data.backup_encrypt}
                                onChange={(e) => settingsForm.setData('backup_encrypt', e.target.checked)}
                                className="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                            />
                            <div>
                                <p className="text-xs font-bold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                                    <ShieldCheck size={13} className="text-emerald-600" />
                                    تشفير AES-256 (.enc)
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">حماية الملف بـ HMAC-SHA256 ومفتاح الخادم</p>
                            </div>
                        </label>

                        <label className={`flex items-start gap-2.5 p-3 rounded-md border border-slate-200 dark:border-slate-700/80 bg-slate-50/50 dark:bg-slate-800/30 ${offsite_configured ? 'cursor-pointer' : 'opacity-80'}`}>
                            <input
                                type="checkbox"
                                checked={settingsForm.data.backup_offsite_enabled}
                                disabled={!offsite_configured && !settingsForm.data.backup_offsite_enabled}
                                onChange={(e) => settingsForm.setData('backup_offsite_enabled', e.target.checked)}
                                className="mt-0.5 rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500 disabled:opacity-50"
                            />
                            <div>
                                <p className="text-xs font-bold text-slate-800 dark:text-slate-100 flex items-center gap-1.5 flex-wrap">
                                    <Cloud size={13} className="text-sky-600" />
                                    نسخ سحابي ({settings.backup_offsite_disk || 's3'})
                                    <span className={`text-[10px] px-1.5 py-0.5 rounded font-semibold border
                                        ${offsite_configured
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/30'
                                            : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/30'}`}>
                                        {offsite_configured ? 'مهيأ' : 'بانتظار .env'}
                                    </span>
                                </p>
                                <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    {offsite_configured ? 'رفع تلقائي إلى S3 / R2 بعد كل نسخة' : 'أضف مفاتيح S3 / R2 في ملف .env لتفعيله'}
                                </p>
                            </div>
                        </label>
                    </div>

                    {settingsForm.errors.backup_offsite_enabled && (
                        <p className="text-xs font-semibold text-red-600">{settingsForm.errors.backup_offsite_enabled}</p>
                    )}

                    <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pt-1">
                        <div className="flex flex-wrap items-end gap-4">
                            <div>
                                <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                    مدة الاحتفاظ (أيام)
                                </label>
                                <input
                                    type="number"
                                    min="1"
                                    max="365"
                                    value={settingsForm.data.backup_retention_days}
                                    onChange={(e) => settingsForm.setData('backup_retention_days', Number(e.target.value))}
                                    className="w-32 px-3 py-1.5 text-xs font-semibold tabular-nums border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500"
                                />
                                {settingsForm.errors.backup_retention_days && (
                                    <p className="text-[11px] text-red-600 mt-1">{settingsForm.errors.backup_retention_days}</p>
                                )}
                            </div>
                            <div>
                                <label className="block text-xs font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                    الحد الأدنى للنسخ المحفوظة
                                </label>
                                <input
                                    type="number"
                                    min="1"
                                    max="50"
                                    value={settingsForm.data.backup_min_keep}
                                    onChange={(e) => settingsForm.setData('backup_min_keep', Number(e.target.value))}
                                    className="w-32 px-3 py-1.5 text-xs font-semibold tabular-nums border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500"
                                />
                                {settingsForm.errors.backup_min_keep && (
                                    <p className="text-[11px] text-red-600 mt-1">{settingsForm.errors.backup_min_keep}</p>
                                )}
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={settingsForm.processing}
                            className="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold transition-colors disabled:opacity-60"
                        >
                            <Save size={14} />
                            <span>{settingsForm.processing ? 'جاري الحفظ...' : 'حفظ إعدادات النسخ'}</span>
                        </button>
                    </div>
                </form>

                {/* ══════════ INFO BANNER (no backups) ══════════ */}
                {backups.length === 0 && (
                    <div className="bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 rounded-lg p-4 flex items-start gap-3">
                        <AlertTriangle size={20} className="text-amber-500 shrink-0 mt-0.5" />
                        <div>
                            <p className="font-bold text-amber-800 dark:text-amber-300 text-sm">لا توجد نسخ احتياطية</p>
                            <p className="text-amber-700/80 dark:text-amber-400/80 text-xs mt-1">
                                لم يتم إنشاء أي نسخ احتياطية بعد. يُنصح بأخذ نسخة احتياطية بشكل منتظم لحماية بيانات النظام.
                            </p>
                        </div>
                    </div>
                )}

                {/* ══════════ TABLE SECTION ══════════ */}
                {backups.length > 0 && (
                    <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg overflow-hidden">

                        {/* Table Toolbar */}
                        <div className="p-4 border-b border-slate-200 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div className="flex items-center gap-2.5">
                                <div className="p-2 bg-primary-50 dark:bg-primary-500/10 text-primary-600 dark:text-primary-400 rounded-md border border-primary-100 dark:border-primary-500/20">
                                    <Archive size={16} />
                                </div>
                                <div>
                                    <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                        سجل النسخ الاحتياطية
                                    </h3>
                                    <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                                        {displayedBackups.length} نسخة {searchQuery ? '(نتيجة البحث)' : ''}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-center gap-2.5">
                                {/* Search */}
                                <div className="relative">
                                    <Search size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                                    <input
                                        type="text"
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        placeholder="بحث عن نسخة..."
                                        className="pr-9 pl-7 py-1.5 text-xs font-medium border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 w-52 transition-colors"
                                    />
                                    {searchQuery && (
                                        <button onClick={() => setSearchQuery('')} className="absolute left-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                                            <X size={12} />
                                        </button>
                                    )}
                                </div>

                                {/* Sort */}
                                <select
                                    value={sortBy}
                                    onChange={(e) => setSortBy(e.target.value)}
                                    className="text-xs font-medium border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-300 py-1.5 px-3 focus:outline-none focus:ring-2 focus:ring-primary-500/20"
                                >
                                    <option value="date_desc">الأحدث أولاً</option>
                                    <option value="date_asc">الأقدم أولاً</option>
                                    <option value="size_desc">الأكبر حجماً</option>
                                    <option value="size_asc">الأصغر حجماً</option>
                                    <option value="name_asc">أبجدياً</option>
                                </select>
                            </div>
                        </div>

                        {/* Bulk Actions Bar */}
                        {selectedBackups.size > 0 && (
                            <div className="px-4 py-2.5 bg-primary-50 dark:bg-primary-500/10 border-b border-primary-100 dark:border-primary-500/20 flex items-center justify-between gap-4">
                                <span className="text-xs font-bold text-primary-700 dark:text-primary-300">
                                    تم تحديد {selectedBackups.size} نسخة
                                </span>
                                <button
                                    onClick={handleBulkDelete}
                                    disabled={isBulkDeleting}
                                    className="flex items-center gap-1.5 px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded text-xs font-semibold transition-colors disabled:opacity-60"
                                >
                                    {isBulkDeleting ? <RotateCcw size={12} className="animate-spin" /> : <Trash2 size={12} />}
                                    <span>حذف المحدد</span>
                                </button>
                            </div>
                        )}

                        {/* Table */}
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm text-right">
                                <thead className="bg-slate-50 dark:bg-slate-800/60 text-xs text-slate-600 dark:text-slate-400 font-semibold border-b border-slate-200 dark:border-slate-800">
                                    <tr>
                                        <th className="px-4 py-3 w-10">
                                            <input
                                                type="checkbox"
                                                checked={allSelected}
                                                onChange={toggleSelectAll}
                                                className="rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                                            />
                                        </th>
                                        <th className="px-4 py-3 text-right">اسم الملف</th>
                                        <th className="px-4 py-3">الحجم</th>
                                        <th className="px-4 py-3">تاريخ الإنشاء</th>
                                        <th className="px-4 py-3">المدة المنقضية</th>
                                        <th className="px-4 py-3 text-center">الإجراءات</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                                    {displayedBackups.length === 0 ? (
                                        <tr>
                                            <td colSpan="6" className="px-4 py-14 text-center">
                                                <div className="flex flex-col items-center gap-2.5 text-slate-400">
                                                    <ServerCrash size={36} className="opacity-30" />
                                                    <p className="font-semibold text-sm">لا توجد نتائج للبحث</p>
                                                    <button onClick={() => setSearchQuery('')} className="text-xs text-primary-600 hover:underline">
                                                        مسح البحث
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    ) : (
                                        displayedBackups.map((backup, index) => {
                                            const isSelected = selectedBackups.has(backup.name);
                                            const isDeleting = deletingFile === backup.name;
                                            const isLatest   = index === 0 && sortBy === 'date_desc';

                                            return (
                                                <tr
                                                    key={backup.name}
                                                    className={`hover:bg-slate-50 dark:hover:bg-slate-800/30 transition-colors ${isSelected ? 'bg-primary-50/40 dark:bg-primary-500/5' : ''}`}
                                                >
                                                    <td className="px-4 py-3">
                                                        <input
                                                            type="checkbox"
                                                            checked={isSelected}
                                                            onChange={() => toggleSelect(backup.name)}
                                                            className="rounded border-slate-300 dark:border-slate-600 text-primary-600 focus:ring-primary-500"
                                                        />
                                                    </td>

                                                    {/* File Name + Badges */}
                                                    <td className="px-4 py-3">
                                                        <div className="flex items-center gap-3">
                                                            <div className="h-8 w-8 rounded-md bg-primary-50 dark:bg-primary-500/10 flex items-center justify-center text-primary-600 dark:text-primary-400 shrink-0 border border-primary-100 dark:border-primary-500/20">
                                                                <Database size={15} />
                                                            </div>
                                                            <div>
                                                                <p className="font-mono font-semibold text-slate-800 dark:text-slate-200 text-xs text-left" dir="ltr">
                                                                    {backup.name}
                                                                </p>
                                                                <div className="flex flex-wrap items-center gap-1.5 mt-1">
                                                                    {isLatest && (
                                                                        <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/30 px-1.5 py-0.5 rounded">
                                                                            <CheckCircle2 size={9} />
                                                                            الأحدث
                                                                        </span>
                                                                    )}
                                                                    {backup.is_compressed && (
                                                                        <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-sky-700 dark:text-sky-400 bg-sky-50 dark:bg-sky-500/10 border border-sky-200 dark:border-sky-500/30 px-1.5 py-0.5 rounded">
                                                                            <FileArchive size={9} />
                                                                            مضغوط (GZIP)
                                                                        </span>
                                                                    )}
                                                                    {backup.is_encrypted && (
                                                                        <span className="inline-flex items-center gap-1 text-[10px] font-semibold text-indigo-700 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-500/10 border border-indigo-200 dark:border-indigo-500/30 px-1.5 py-0.5 rounded">
                                                                            <Lock size={9} />
                                                                            مشفر (AES-256)
                                                                        </span>
                                                                    )}
                                                                    {!backup.is_compressed && !backup.is_encrypted && (
                                                                        <span className="inline-flex items-center text-[10px] font-medium text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-1.5 py-0.5 rounded">
                                                                            SQL خام
                                                                        </span>
                                                                    )}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </td>

                                                    {/* Size */}
                                                    <td className="px-4 py-3">
                                                        <span className="font-mono text-xs font-semibold tabular-nums text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-2 py-0.5 rounded inline-block" dir="ltr">
                                                            {backup.size}
                                                        </span>
                                                    </td>

                                                    {/* Date */}
                                                    <td className="px-4 py-3">
                                                        <div className="flex items-center gap-1.5 text-xs font-medium text-slate-600 dark:text-slate-400 tabular-nums">
                                                            <Calendar size={13} className="text-slate-400" />
                                                            <span dir="ltr">{backup.date}</span>
                                                        </div>
                                                    </td>

                                                    {/* Age */}
                                                    <td className="px-4 py-3">
                                                        <span className="text-xs font-medium text-slate-500 dark:text-slate-400">
                                                            {backup.age}
                                                        </span>
                                                    </td>

                                                    {/* Actions */}
                                                    <td className="px-4 py-3 text-center">
                                                        <div className="flex items-center justify-center gap-1.5">
                                                            <button
                                                                onClick={() => openInternalRestore(backup)}
                                                                title="استعادة هذه النسخة"
                                                                className="h-8 w-8 flex items-center justify-center rounded text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-500/10 hover:bg-amber-100 dark:hover:bg-amber-500/20 border border-amber-200 dark:border-amber-500/30 transition-colors"
                                                            >
                                                                <RotateCcw size={14} />
                                                            </button>
                                                            <a
                                                                href={route('admin.backups.download', backup.name)}
                                                                title="تحميل النسخة"
                                                                className="h-8 w-8 flex items-center justify-center rounded text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-500/10 hover:bg-emerald-100 dark:hover:bg-emerald-500/20 border border-emerald-200 dark:border-emerald-500/30 transition-colors"
                                                            >
                                                                <Download size={14} />
                                                            </a>
                                                            <button
                                                                onClick={() => handleDelete(backup.name)}
                                                                disabled={isDeleting}
                                                                title="حذف النسخة"
                                                                className="h-8 w-8 flex items-center justify-center rounded text-red-600 dark:text-red-400 bg-red-50 dark:bg-red-500/10 hover:bg-red-100 dark:hover:bg-red-500/20 border border-red-200 dark:border-red-500/30 transition-colors disabled:opacity-50"
                                                            >
                                                                {isDeleting
                                                                    ? <RotateCcw size={13} className="animate-spin" />
                                                                    : <Trash2 size={14} />
                                                                }
                                                            </button>
                                                        </div>
                                                    </td>
                                                </tr>
                                            );
                                        })
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {/* Footer */}
                        <div className="px-4 py-2.5 bg-slate-50 dark:bg-slate-800/40 border-t border-slate-200 dark:border-slate-800 text-xs text-slate-500 dark:text-slate-400 font-medium flex flex-wrap items-center justify-between gap-2">
                            <span className="tabular-nums">
                                عرض {displayedBackups.length} من {backups.length} نسخة
                            </span>
                            {stats.backup_directory && (
                                <span className="font-mono text-[11px] opacity-70" dir="ltr">
                                    {stats.backup_directory}
                                </span>
                            )}
                        </div>
                    </div>
                )}

                {/* ══════════ TIPS SECTION ══════════ */}
                <div className="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 rounded-lg p-4">
                    <div className="flex items-center gap-2 mb-3">
                        <Info size={15} className="text-primary-600" />
                        <h4 className="text-xs font-bold text-slate-800 dark:text-slate-200">إرشادات استمرارية الأعمال والنسخ الاحتياطي</h4>
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        {[
                            { icon: RefreshCw,    title: 'نسخة يومية تلقائية', desc: 'أبقِ الجدولة اليومية مفعّلة لضمان وجود نسخة حديثة كل يوم.' },
                            { icon: HardDrive,    title: 'حفظ خارج الخادم',   desc: 'قم بتحميل النسخ أو ربط تخزين سحابي (S3 / R2) عبر ملف .env.' },
                            { icon: CheckCircle2, title: 'حماية الحد الأدنى',  desc: 'لن تحذف سياسة الاحتفاظ النسخ الأحدث ضمن الحد الأدنى المحدد.' },
                        ].map(({ icon: Icon, title, desc }) => (
                            <div key={title} className="flex items-start gap-2.5">
                                <div className="h-7 w-7 rounded bg-primary-50 dark:bg-primary-500/10 flex items-center justify-center text-primary-600 shrink-0 mt-0.5 border border-primary-100 dark:border-primary-500/20">
                                    <Icon size={14} />
                                </div>
                                <div>
                                    <p className="text-xs font-bold text-slate-700 dark:text-slate-200">{title}</p>
                                    <p className="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">{desc}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>

            {/* ══════════ RESTORE MODAL (INTERNAL / EXTERNAL) ══════════ */}
            <Modal show={Boolean(restoreTarget)} onClose={closeRestoreModal} maxWidth="md">
                <form onSubmit={handleRestoreSubmit} className="p-6 space-y-4">
                    <div className="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-slate-800">
                        <div className="flex items-center gap-3">
                            <div className="h-10 w-10 rounded-md bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 flex items-center justify-center text-amber-600 shrink-0">
                                {restoreTarget?.type === 'external' ? <UploadCloud size={20} /> : <RotateCcw size={20} />}
                            </div>
                            <div>
                                <h3 className="font-bold text-slate-900 dark:text-white text-sm">
                                    {restoreTarget?.type === 'external' ? 'استعادة نسخة احتياطية خارجية' : 'استعادة نسخة احتياطية داخلية'}
                                </h3>
                                <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    سيتم إنشاء نسخة أمان تلقائية للبيانات الحالية قبل الاستعادة
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={closeRestoreModal}
                            disabled={restoreForm.processing}
                            className="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 p-1 rounded"
                        >
                            <X size={18} />
                        </button>
                    </div>

                    {/* Warning Banner */}
                    <div className="bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 rounded-md p-3 flex items-start gap-2.5">
                        <AlertTriangle size={16} className="text-red-500 shrink-0 mt-0.5" />
                        <p className="text-xs text-red-700 dark:text-red-300 font-medium leading-relaxed">
                            تحذير: ستؤدي عملية الاستعادة إلى استبدال جميع جداول وبيانات قاعدة البيانات الحالية بمحتوى النسخة المختارة.
                        </p>
                    </div>

                    {/* Internal Backup Details */}
                    {restoreTarget?.type === 'internal' && restoreTarget.backup && (
                        <div className="bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 rounded-md p-3.5 space-y-2">
                            <div className="flex items-center justify-between text-xs gap-2">
                                <span className="text-slate-500 dark:text-slate-400 font-semibold">اسم الملف:</span>
                                <span className="font-mono font-semibold text-slate-800 dark:text-slate-200" dir="ltr">
                                    {restoreTarget.backup.name}
                                </span>
                            </div>
                            <div className="flex items-center justify-between text-xs gap-2">
                                <span className="text-slate-500 dark:text-slate-400 font-semibold">النوع / الحجم:</span>
                                <span className="font-medium text-slate-700 dark:text-slate-300">
                                    {restoreTarget.backup.type_label} — <span dir="ltr" className="font-mono tabular-nums">{restoreTarget.backup.size}</span>
                                </span>
                            </div>
                        </div>
                    )}

                    {/* External File Upload */}
                    {restoreTarget?.type === 'external' && (
                        <div className="space-y-3">
                            <label
                                onDragOver={(e) => { e.preventDefault(); setIsDragging(true); }}
                                onDragLeave={() => setIsDragging(false)}
                                onDrop={(e) => {
                                    e.preventDefault();
                                    setIsDragging(false);
                                    handleExternalFileSelect(e.dataTransfer.files?.[0]);
                                }}
                                className={`flex flex-col items-center justify-center gap-2 border-2 border-dashed rounded-lg p-5 cursor-pointer transition-colors
                                    ${isDragging
                                        ? 'border-amber-500 bg-amber-50/70 dark:bg-amber-500/10'
                                        : 'border-slate-300 dark:border-slate-700 hover:border-amber-400 bg-slate-50/50 dark:bg-slate-800/40'}`}
                            >
                                <FileUp size={26} className="text-amber-500" />
                                {restoreForm.data.backup_file ? (
                                    <div className="text-center">
                                        <p className="text-xs font-mono font-semibold text-slate-800 dark:text-slate-200" dir="ltr">
                                            {restoreForm.data.backup_file.name}
                                        </p>
                                        <p className="text-[11px] text-slate-500 mt-0.5 tabular-nums">
                                            {(restoreForm.data.backup_file.size / 1048576).toFixed(2)} MB — اضغط لتغيير الملف
                                        </p>
                                    </div>
                                ) : (
                                    <div className="text-center">
                                        <p className="text-xs font-semibold text-slate-700 dark:text-slate-300">
                                            اسحب ملف <span className="font-mono">.sql / .sql.gz / .sql.gz.enc</span> هنا أو اضغط للاختيار
                                        </p>
                                        <p className="text-[11px] text-slate-400 mt-1">
                                            الحد الأقصى لحجم الرفع على الخادم: {stats.max_upload_size || '2M'}
                                        </p>
                                    </div>
                                )}
                                <input
                                    type="file"
                                    accept=".sql,.gz,.enc"
                                    className="hidden"
                                    onChange={(e) => handleExternalFileSelect(e.target.files?.[0])}
                                />
                            </label>

                            {restoreForm.errors.backup_file && (
                                <p className="text-xs font-semibold text-red-600">{restoreForm.errors.backup_file}</p>
                            )}

                            <label className="flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-300 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    checked={restoreForm.data.save_copy}
                                    onChange={(e) => restoreForm.setData('save_copy', e.target.checked)}
                                    className="rounded border-slate-300 dark:border-slate-600 text-amber-600 focus:ring-amber-500"
                                />
                                <span>الاحتفاظ بنسخة من الملف المرفوع في سجل النسخ الداخلية</span>
                            </label>
                        </div>
                    )}

                    {/* Password Confirmation */}
                    <div className="space-y-1.5">
                        <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            كلمة مرور حسابك لتأكيد الاستعادة
                        </label>
                        <div className="relative">
                            <Lock size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input
                                type="password"
                                value={restoreForm.data.password}
                                onChange={(e) => restoreForm.setData('password', e.target.value)}
                                placeholder="أدخل كلمة المرور الحالية..."
                                required
                                autoComplete="current-password"
                                className="w-full pr-9 pl-3 py-2 text-xs font-medium border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-amber-500/20 focus:border-amber-500"
                            />
                        </div>
                        {restoreForm.errors.password && (
                            <p className="text-xs font-semibold text-red-600">{restoreForm.errors.password}</p>
                        )}
                    </div>

                    {/* Upload Progress */}
                    {restoreForm.progress && (
                        <div className="space-y-1">
                            <div className="flex justify-between text-[11px] font-semibold text-slate-500 tabular-nums">
                                <span>جاري رفع الملف...</span>
                                <span>{restoreForm.progress.percentage}%</span>
                            </div>
                            <div className="w-full h-1.5 bg-slate-100 dark:bg-slate-800 rounded overflow-hidden">
                                <div
                                    className="h-full bg-amber-500 transition-all duration-200"
                                    style={{ width: `${restoreForm.progress.percentage}%` }}
                                />
                            </div>
                        </div>
                    )}

                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <SecondaryButton type="button" onClick={closeRestoreModal} disabled={restoreForm.processing}>
                            إلغاء
                        </SecondaryButton>
                        <button
                            type="submit"
                            disabled={
                                restoreForm.processing ||
                                !restoreForm.data.password ||
                                (restoreTarget?.type === 'external' && !restoreForm.data.backup_file)
                            }
                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded bg-amber-600 hover:bg-amber-700 text-white text-xs font-semibold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {restoreForm.processing ? (
                                <>
                                    <RotateCcw size={14} className="animate-spin" />
                                    <span>جاري الاستعادة...</span>
                                </>
                            ) : (
                                <>
                                    <RotateCcw size={14} />
                                    <span>تأكيد الاستعادة</span>
                                </>
                            )}
                        </button>
                    </div>
                </form>
            </Modal>

            {/* ══════════ DELETE ALL MODAL (WITH PASSWORD CONFIRMATION) ══════════ */}
            <Modal show={showDeleteAll} onClose={closeDeleteAllModal} maxWidth="sm">
                <form onSubmit={handleDeleteAll} className="p-6 space-y-4">
                    <div className="flex items-center gap-3">
                        <div className="h-10 w-10 rounded-md bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 flex items-center justify-center text-red-600 shrink-0">
                            <AlertTriangle size={20} />
                        </div>
                        <div>
                            <h3 className="font-bold text-slate-900 dark:text-white text-sm">حذف جميع النسخ</h3>
                            <p className="text-xs text-slate-500 dark:text-slate-400 mt-0.5">إجراء لا يمكن التراجع عنه</p>
                        </div>
                    </div>

                    <p className="text-xs text-slate-600 dark:text-slate-400 leading-relaxed">
                        هل أنت متأكد من حذف جميع النسخ الاحتياطية (<span className="font-bold tabular-nums">{backups.length}</span> نسخة)؟
                    </p>
                    <p className="text-xs text-red-700 dark:text-red-400 font-semibold bg-red-50 dark:bg-red-500/10 border border-red-200 dark:border-red-500/30 px-3 py-2 rounded-md">
                        تحذير: لن تتمكن من استعادة هذه النسخ بعد الحذف.
                    </p>

                    <div className="space-y-1.5">
                        <label className="block text-xs font-semibold text-slate-700 dark:text-slate-300">
                            أدخل كلمة المرور للتأكيد
                        </label>
                        <div className="relative">
                            <Lock size={14} className="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                            <input
                                type="password"
                                value={deleteAllForm.data.password}
                                onChange={(e) => deleteAllForm.setData('password', e.target.value)}
                                placeholder="كلمة مرور مدير النظام..."
                                required
                                autoComplete="current-password"
                                className="w-full pr-9 pl-3 py-2 text-xs font-medium border border-slate-200 dark:border-slate-700 rounded bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                            />
                        </div>
                        {deleteAllForm.errors.password && (
                            <p className="text-xs font-semibold text-red-600">{deleteAllForm.errors.password}</p>
                        )}
                    </div>

                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <SecondaryButton type="button" onClick={closeDeleteAllModal} disabled={deleteAllForm.processing}>
                            إلغاء
                        </SecondaryButton>
                        <DangerButton type="submit" disabled={deleteAllForm.processing || !deleteAllForm.data.password}>
                            {deleteAllForm.processing ? (
                                <span className="flex items-center gap-1.5"><RotateCcw size={13} className="animate-spin" /> جاري الحذف...</span>
                            ) : (
                                'نعم، احذف الكل'
                            )}
                        </DangerButton>
                    </div>
                </form>
            </Modal>
        </AdminLayout>
    );
}
