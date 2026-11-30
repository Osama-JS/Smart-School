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
            search: filters.search || '',
            department_id: filters.department_id || '',
            job_grade_id: filters.job_grade_id || '',
            status: filters.status || 'all',
            hire_date_start: filters.hire_date_start || '',
            hire_date_end: filters.hire_date_end || '',
        };

        if (targetScope === 'selected_only') {
            payload.employee_ids = selectedIds;
        }

        router.post(route('hr.employees.bulk-reset-password'), payload, {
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
                title: 'الموظفون المحددون في الجدول فقط',
                desc: 'سيتم التحديث للصفوف التي قمت بتحديدها يدوياً.',
                badge: `${selectedIds.length} محدد`,
                icon: CheckSquare,
            }]
            : []),
        {
            value: 'all_filtered',
            title: 'جميع الموظفين في الفلتر الحالي',
            desc: 'توليد كلمات مرور جديدة لكافة الموظفين المطابقين للبحث.',
            badge: `${totalFiltered} موظف`,
            icon: Users,
        },
        {
            value: 'missing_only',
            title: 'الموظفون بدون كلمة مرور محفوظة فقط',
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
            desc: 'سهلة القراءة والإدخال السريع لكل موظف.',
            icon: Hash,
        },
        {
            value: 'alnum_8',
            title: '8 خانات (حروف وأرقام)',
            example: 'مثال: ab4829kp',
            desc: 'مستوى أمان أعلى مع كلمة مستقلة لكل موظف.',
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
                <div className="h-1.5 w-full bg-gradient-to-l from-amber-500 via-orange-500 to-emerald-500" />

                {/* Header */}
                <div className="flex items-center justify-between px-6 py-5 border-b border-slate-100 dark:border-slate-800 bg-gradient-to-l from-amber-50/70 via-white to-white dark:from-amber-950/20 dark:via-slate-900 dark:to-slate-900">
                    <div className="flex items-center gap-3.5">
                        <div className="w-11 h-11 rounded-2xl bg-gradient-to-br from-amber-500 to-orange-600 text-white shadow-lg shadow-amber-500/25 flex items-center justify-center shrink-0">
                            <KeyRound size={22} />
                        </div>
                        <div>
                            <h3 className="text-lg font-black text-slate-800 dark:text-white tracking-tight">
                                إعادة تعيين كلمات مرور الموظفين جماعياً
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
                            سيقوم النظام بتحديث كلمات مرور الدخول وحفظ نسخة مشفرة قابلة للطباعة داخل بطاقات بيانات الموظفين (PDF) وفق النطاق الذي تختاره أدناه.
                        </p>
                    </div>

                    {/* Section 1: Target Scope */}
                    <div className="space-y-2.5">
                        <label className="block text-xs font-black text-slate-700 dark:text-slate-200">
                            1. نطاق الموظفين المستهدفين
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
                                                <div className="text-sm font-black text-slate-800 dark:text-white flex items-center gap-2">
                                                    <span>{opt.title}</span>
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
                        {errors.employee_ids && (
                            <p className="text-xs font-bold text-rose-500">{errors.employee_ids}</p>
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
                                                ? 'border-emerald-500 bg-emerald-50/60 dark:bg-emerald-950/20 shadow-sm'
                                                : 'border-slate-200/80 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700 bg-white dark:bg-slate-900'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between">
                                            <div className={`w-8 h-8 rounded-xl flex items-center justify-center ${
                                                active
                                                    ? 'bg-emerald-600 text-white'
                                                    : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'
                                            }`}>
                                                <Icon size={16} />
                                            </div>
                                            {active && <CheckCircle2 size={16} className="text-emerald-600" />}
                                        </div>
                                        <div>
                                            <div className="text-xs font-black text-slate-800 dark:text-white">
                                                {opt.title}
                                            </div>
                                            <div className="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 mt-0.5">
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
                                    <Type size={14} className="text-emerald-600" />
                                    كلمة المرور الموحدة
                                </label>
                                <button
                                    type="button"
                                    onClick={() => {
                                        setManualPassword(generateQuickManualPassword());
                                        setShowPassword(true);
                                        setErrors({});
                                    }}
                                    className="inline-flex items-center gap-1 text-xs font-bold text-emerald-600 hover:text-emerald-700 dark:text-emerald-400"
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
                                    className="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-sm font-bold text-left pl-10 pr-4 py-2.5 focus:border-emerald-500 focus:ring-emerald-500"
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
