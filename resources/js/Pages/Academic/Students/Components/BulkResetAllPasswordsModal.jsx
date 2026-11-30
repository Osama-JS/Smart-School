import React, { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    KeyRound, X, Sparkles, Lock, Eye, EyeOff, RefreshCw,
    Users, CheckSquare, UserX, Loader2, ShieldAlert, Hash, Type, CheckCircle2
} from 'lucide-react';

function generateQuickManualPassword() {
    return String(Math.floor(100000 + Math.random() * 900000));
}

export default function BulkResetAllPasswordsModal({
    isOpen,
    onClose,
    totalFiltered = 0,
    selectedIds = [],
    filters = {},
}) {
    const hasSelection = selectedIds.length > 0;
    const [targetScope, setTargetScope] = useState(hasSelection ? 'selected_only' : 'all_filtered');
    const [passwordMode, setPasswordMode] = useState('digits_6'); // 'digits_6' | 'alnum_8' | 'manual'
    const [manualPassword, setManualPassword] = useState('');
    const [showPassword, setShowPassword] = useState(true);
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState({});

    useEffect(() => {
        if (isOpen) {
            setTargetScope(selectedIds.length > 0 ? 'selected_only' : 'all_filtered');
            setPasswordMode('digits_6');
            setManualPassword('');
            setShowPassword(true);
            setProcessing(false);
            setErrors({});
        }
    }, [isOpen, selectedIds.length]);

    useEffect(() => {
        if (!isOpen) return;
        const onKeyDown = (e) => {
            if (e.key === 'Escape' && !processing) onClose();
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [isOpen, processing, onClose]);

    if (!isOpen) return null;

    const trimmedManual = manualPassword.trim();
    const isManualValid = passwordMode !== 'manual' || (trimmedManual.length >= 4 && trimmedManual.length <= 50);
    const canSubmit = !processing && isManualValid;

    const handleSubmit = (e) => {
        e.preventDefault();
        if (!canSubmit) {
            setErrors({ manual_password: 'يرجى إدخال كلمة مرور موحدة لا تقل عن 4 خانات.' });
            return;
        }

        const payload = {
            target_scope: targetScope,
            password_mode: passwordMode,
            manual_password: passwordMode === 'manual' ? trimmedManual : '',
        };

        if (targetScope === 'selected_only') {
            payload.student_ids = selectedIds;
        }

        if (filters.search) payload.search = filters.search;
        if (filters.academic_year_id) payload.academic_year_id = filters.academic_year_id;
        if (filters.section_id) payload.section_id = filters.section_id;
        if (filters.grade_id) payload.grade_id = filters.grade_id;
        if (filters.division_id) payload.division_id = filters.division_id;
        if (filters.status_tab && filters.status_tab !== 'all') payload.status_tab = filters.status_tab;
        if (filters.transport) payload.transport = filters.transport;
        if (filters.account_status) payload.account_status = filters.account_status;
        if (filters.medical) payload.medical = filters.medical;

        router.post(route('academic.students.bulk-reset-password'), payload, {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setErrors({});
            },
            onSuccess: () => {
                onClose();
            },
            onError: (errs) => {
                setErrors(errs || {});
            },
            onFinish: () => {
                setProcessing(false);
            },
        });
    };

    const scopeOptions = [
        ...(hasSelection
            ? [{
                value: 'selected_only',
                title: 'الطلاب المحددون في الجدول فقط',
                desc: 'سيتم التحديث للطلاب الذين قمت بتحديدهم يدوياً.',
                badge: `${selectedIds.length} محدد`,
                icon: CheckSquare,
            }]
            : []),
        {
            value: 'all_filtered',
            title: 'جميع الطلاب في الفلتر الحالي',
            desc: 'توليد كلمات مرور جديدة لكافة الطلاب المطابقين للبحث.',
            badge: `${totalFiltered} طالب`,
            icon: Users,
        },
        {
            value: 'missing_only',
            title: 'الطلاب بدون كلمة مرور محفوظة فقط',
            desc: 'خيار آمن لتوليد كلمات مرور لمن لا يملك كلمة ظاهرة للطباعة فقط.',
            badge: 'آمن للطباعة',
            icon: UserX,
        },
    ];

    const modeOptions = [
        {
            value: 'digits_6',
            title: '6 أرقام عشوائية',
            example: 'مثال: 347559',
            desc: 'سهلة القراءة والإدخال السريع لكل طالب.',
            icon: Hash,
        },
        {
            value: 'alnum_8',
            title: '8 خانات (حروف وأرقام)',
            example: 'مثال: ab4829kp',
            desc: 'مستوى أمان أعلى مع كلمة مستقلة لكل طالب.',
            icon: Sparkles,
        },
        {
            value: 'manual',
            title: 'كلمة مرور موحدة',
            example: 'تُكتب يدوياً',
            desc: 'تعيين نفس كلمة المرور لجميع المستهدفين.',
            icon: Lock,
        },
    ];

    return (
        <div className="fixed inset-0 z-50 flex items-center justify-center p-4" dir="rtl">
            <div
                className="absolute inset-0 bg-slate-900/60 backdrop-blur-md animate-fade-in"
                onClick={() => !processing && onClose()}
            />

            <div className="relative bg-white dark:bg-slate-900 rounded-3xl shadow-2xl w-full max-w-2xl z-10 overflow-hidden border border-slate-200/80 dark:border-slate-800 animate-scale-in">
                {/* Top Accent Bar */}
                <div className="h-1.5 w-full bg-gradient-to-l from-amber-500 via-orange-500 to-sky-500" />

                {/* Header */}
                <div className="flex items-center justify-between px-6 py-5 border-b border-slate-100 dark:border-slate-800 bg-gradient-to-l from-amber-50/70 via-white to-white dark:from-amber-950/20 dark:via-slate-900 dark:to-slate-900">
                    <div className="flex items-center gap-3.5">
                        <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-lg shadow-amber-500/25 flex items-center justify-center shrink-0">
                            <KeyRound size={22} />
                        </div>
                        <div>
                            <h3 className="text-lg font-black text-slate-800 dark:text-white tracking-tight">
                                إعادة تعيين كلمات مرور الطلاب جماعياً
                            </h3>
                            <p className="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-0.5">
                                تجهيز وتحديث كلمات المرور لتكون جاهزة فوراً للطباعة في بطاقات PDF
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        disabled={processing}
                        onClick={onClose}
                        className="p-2 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                    >
                        <X size={20} />
                    </button>
                </div>

                {/* Body */}
                <form onSubmit={handleSubmit} className="p-6 space-y-6 max-h-[78vh] overflow-y-auto">
                    {/* Info Notice */}
                    <div className="flex items-start gap-3 p-3.5 rounded-2xl bg-amber-50/90 dark:bg-amber-950/25 border border-amber-200/80 dark:border-amber-800/50 text-amber-900 dark:text-amber-200">
                        <ShieldAlert size={18} className="text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                        <p className="text-xs font-bold leading-relaxed">
                            سيتم توليد وحفظ كلمات مرور جديدة للطلاب ضمن النطاق المحدد (إجمالي النتائج في الفلتر الحالي: <strong className="font-black">{totalFiltered}</strong>) لتكون جاهزة للطباعة في ملف PDF.
                        </p>
                    </div>

                    {/* Section 1: Target Scope */}
                    <div className="space-y-2.5">
                        <label className="block text-xs font-black text-slate-700 dark:text-slate-200">
                            1. نطاق الطلاب المستهدفين
                        </label>
                        <div className="grid grid-cols-1 gap-2.5">
                            {scopeOptions.map((opt) => {
                                const Icon = opt.icon;
                                const active = targetScope === opt.value;
                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        onClick={() => setTargetScope(opt.value)}
                                        className={`w-full text-right p-3.5 rounded-2xl border-2 transition-all flex items-center justify-between gap-3 ${
                                            active
                                                ? 'border-amber-500 bg-amber-50/60 dark:bg-amber-950/20 shadow-sm'
                                                : 'border-slate-200/80 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700 bg-white dark:bg-slate-900'
                                        }`}
                                    >
                                        <div className="flex items-center gap-3 min-w-0">
                                            <div className={`w-9 h-9 rounded-xl flex items-center justify-center shrink-0 ${
                                                active
                                                    ? 'bg-amber-500 text-white'
                                                    : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
                                            }`}>
                                                <Icon size={17} />
                                            </div>
                                            <div className="min-w-0">
                                                <div className="text-sm font-black text-slate-800 dark:text-white">
                                                    {opt.title}
                                                </div>
                                                <p className="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                                    {opt.desc}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2 shrink-0">
                                            <span className={`px-2.5 py-1 rounded-full text-[11px] font-black ${
                                                active
                                                    ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300'
                                                    : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                                            }`}>
                                                {opt.badge}
                                            </span>
                                            {active && <CheckCircle2 size={18} className="text-amber-500" />}
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                        {errors.student_ids && (
                            <p className="text-xs font-bold text-rose-500">{errors.student_ids}</p>
                        )}
                    </div>

                    {/* Section 2: Password Mode */}
                    <div className="space-y-2.5">
                        <label className="block text-xs font-black text-slate-700 dark:text-slate-200">
                            2. نمط توليد كلمة المرور
                        </label>
                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            {modeOptions.map((opt) => {
                                const Icon = opt.icon;
                                const active = passwordMode === opt.value;
                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        onClick={() => {
                                            setPasswordMode(opt.value);
                                            setErrors({});
                                        }}
                                        className={`text-right p-3.5 rounded-2xl border-2 transition-all flex flex-col justify-between gap-2 ${
                                            active
                                                ? 'border-sky-500 bg-sky-50/60 dark:bg-sky-950/20 shadow-sm'
                                                : 'border-slate-200/80 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700 bg-white dark:bg-slate-900'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between">
                                            <div className={`w-8 h-8 rounded-xl flex items-center justify-center ${
                                                active
                                                    ? 'bg-sky-600 text-white'
                                                    : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
                                            }`}>
                                                <Icon size={16} />
                                            </div>
                                            {active && <CheckCircle2 size={16} className="text-sky-600" />}
                                        </div>
                                        <div>
                                            <div className="text-xs font-black text-slate-800 dark:text-white">
                                                {opt.title}
                                            </div>
                                            <div className="text-[11px] font-bold text-sky-700 dark:text-sky-400 mt-0.5">
                                                {opt.example}
                                            </div>
                                            <p className="text-[10.5px] font-medium text-slate-500 dark:text-slate-400 mt-1 leading-snug">
                                                {opt.desc}
                                            </p>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Manual Password Input */}
                    {passwordMode === 'manual' && (
                        <div className="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 space-y-2.5 animate-fade-in">
                            <div className="flex items-center justify-between">
                                <label className="text-xs font-black text-slate-700 dark:text-slate-200 flex items-center gap-1.5">
                                    <Type size={14} className="text-sky-600" />
                                    كلمة المرور الموحدة
                                </label>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setManualPassword(generateQuickManualPassword());
                                        setShowPassword(true);
                                        setErrors({});
                                    }}
                                    className="inline-flex items-center gap-1 text-xs font-bold text-sky-600 hover:text-sky-700 dark:text-sky-400"
                                >
                                    <RefreshCw size={12} />
                                    اقتراح رقم سهل
                                </button>
                            </div>
                            <div className="relative">
                                <input
                                    type={showPassword ? 'text' : 'password'}
                                    value={manualPassword}
                                    onChange={(e) => {
                                        setManualPassword(e.target.value);
                                        if (errors.manual_password) setErrors({});
                                    }}
                                    placeholder="أدخل كلمة المرور الموحدة (4 خانات فأكثر)..."
                                    dir="ltr"
                                    className="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm font-bold text-left pl-10 pr-4 py-2.5 focus:border-sky-500 focus:ring-sky-500"
                                />
                                <button
                                    type="button"
                                    onClick={() => setShowPassword(!showPassword)}
                                    className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-300"
                                >
                                    {showPassword ? <EyeOff size={16} /> : <Eye size={16} />}
                                </button>
                            </div>
                            <div className="flex items-center justify-between text-[11px]">
                                <span className={trimmedManual.length >= 4 ? 'text-emerald-600 font-bold' : 'text-slate-400 font-semibold'}>
                                    {trimmedManual.length >= 4 ? '✓ الطول مناسب' : 'الحد الأدنى 4 خانات'}
                                </span>
                                <span className="text-slate-400 font-mono">{trimmedManual.length} / 50</span>
                            </div>
                            {errors.manual_password && (
                                <p className="text-xs font-bold text-rose-500">{errors.manual_password}</p>
                            )}
                        </div>
                    )}

                    {/* Footer */}
                    <div className="flex items-center justify-end gap-3 pt-4 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            disabled={processing}
                            onClick={onClose}
                            className="px-5 py-2.5 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors"
                        >
                            إلغاء
                        </button>
                        <button
                            type="submit"
                            disabled={!canSubmit}
                            className="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl text-xs font-black bg-gradient-to-l from-amber-500 to-orange-600 hover:from-amber-600 hover:to-orange-700 text-white shadow-lg shadow-amber-500/25 disabled:opacity-50 disabled:cursor-not-allowed transition-all"
                        >
                            {processing ? <Loader2 size={16} className="animate-spin" /> : <KeyRound size={16} />}
                            {processing ? 'جاري التنفيذ...' : 'تنفيذ إعادة التعيين'}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}
